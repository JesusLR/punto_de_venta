<?php
namespace App\Services;

use App\{Producto, FacebookPublication, FacebookPublicationSetting, FacebookPublicationSlot};
use Carbon\Carbon;
use Illuminate\Support\{Str, Facades\DB};
use Illuminate\Validation\ValidationException;

class FacebookPublisher
{
    private $catalog;
    private $client;

    public function __construct(FacebookCatalog $catalog, FacebookPhotoClient $client)
    {
        $this->catalog = $catalog;
        $this->client = $client;
    }

    public function preview(FacebookPublicationSlot $slot, int $userId): FacebookPublication
    {
        $settings = FacebookPublicationSetting::findOrFail(1);
        $snapshot = $this->catalog->select($slot, $settings);
        return $this->createPublication([
            'occurrence_key' => 'manual:'.Str::uuid(), 'slot_id' => $slot->id, 'origin' => 'manual',
            'user_id' => $userId, 'status' => $snapshot ? 'draft' : 'skipped',
            'reason' => $snapshot ? null : $this->emptyReason($slot), 'expires_at' => now()->addMinutes(15),
        ], $snapshot);
    }

    private function createPublication(array $attributes, ?array $snapshot): FacebookPublication
    {
        return DB::transaction(function () use ($attributes, $snapshot) {
            $items = $snapshot['items'] ?? [];
            unset($snapshot['items']);
            $row = FacebookPublication::create(array_merge($attributes, $snapshot ?: []));
            foreach ($items as $item) {
                $row->items()->create(collect($item)->only(['product_id', 'product_name', 'caption', 'photo', 'fingerprint'])->all());
            }
            return $row;
        });
    }

    private function emptyReason(FacebookPublicationSlot $slot): string
    {
        if ($slot->rule === 'manual') return 'La selección manual está vacía o una pieza ya no cumple con existencias, foto o categorías. Revisa los productos elegidos.';
        if ($slot->rule === 'newest') return 'No hay productos recientes con existencias, descripción y foto JPEG/PNG válida.';
        return 'No hay productos elegibles con existencias, descripción y foto JPEG/PNG válida.';
    }

    public function dispatch(): int
    {
        // Only this minute, never replay missed times. All persisted timestamps use app timezone (UTC).
        $local = Carbon::now('America/Mexico_City');
        $count = 0;
        foreach (FacebookPublicationSlot::where('enabled', true)->where('time', $local->format('H:i'))->get() as $slot) {
            $id = DB::transaction(function () use ($slot, $local) {
                $settings = FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
                if (!$settings->enabled) return null;
                $current = FacebookPublicationSlot::find($slot->id);
                if (!$current || !$current->enabled || $current->time !== $local->format('H:i')) return null;
                // Stable per slot/day, including after changing the time. DB UNIQUE backs the row lock.
                $key = 'scheduled:'.$current->id.':'.$local->format('Y-m-d');
                if (FacebookPublication::where('occurrence_key', $key)->exists()) return null;
                $reason = null;
                if (!$this->client->ready()) $reason = 'Envío real deshabilitado o configuración del servidor incompleta.';
                elseif (!FacebookPublication::hasFirstManual()) $reason = 'Falta la primera publicación manual confirmada para esta página.';
                elseif (FacebookPublication::where('status', 'uncertain')->exists()) $reason = 'Hay un envío incierto pendiente de revisión. No se realizaron envíos nuevos.';
                $snapshot = $reason ? null : $this->catalog->select($current, $settings);
                if ($snapshot && $this->recentDuplicate($snapshot['fingerprint'])) {
                    $snapshot = null;
                    $reason = 'Esta misma foto y texto ya se publicaron en los últimos 15 minutos.';
                }
                $row = $this->createPublication([
                    'occurrence_key' => $key, 'slot_id' => $current->id, 'origin' => 'scheduled',
                    'status' => $snapshot ? 'uncertain' : 'skipped',
                    'reason' => $snapshot ? 'Envío reservado; resultado pendiente. No reintentar.' : ($reason ?: $this->emptyReason($current)),
                    'attempted_at' => $snapshot ? now() : null,
                ], $snapshot);
                return $snapshot ? $row->id : null;
            });
            if ($id) { $this->send($id); $count++; }
        }
        return $count;
    }

    public function publishPreview(int $id, int $userId, bool $simulate): FacebookPublication
    {
        $claimed = DB::transaction(function () use ($id, $userId, $simulate) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $row = FacebookPublication::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($row->user_id !== $userId || $row->origin !== 'manual') abort(403);
            if ($row->status !== 'draft' || !$row->expires_at || $row->expires_at->isPast()) {
                throw ValidationException::withMessages(['preview' => 'La vista previa venció o ya se utilizó. Genera otra.']);
            }
            if (!$simulate && (!$this->client->ready() || FacebookPublication::where('status', 'uncertain')->exists())) {
                throw ValidationException::withMessages(['preview' => 'El envío real está deshabilitado, incompleto o tiene un resultado incierto pendiente.']);
            }
            if (!$simulate && $this->recentDuplicate($row->fingerprint)) {
                throw ValidationException::withMessages(['preview' => 'Esta misma foto y texto ya se publicaron en los últimos 15 minutos. Revisa el historial.']);
            }
            $row->update(['status' => 'uncertain', 'attempted_at' => now(), 'reason' => 'Envío reservado; resultado pendiente. No reintentar.']);
            return $row->id;
        });
        return $this->send($claimed, $simulate);
    }

    private function send(int $id, bool $simulate = false): FacebookPublication
    {
        $row = FacebookPublication::with('items')->findOrFail($id);
        if (!$this->stillValid($row)) {
            $row->update(['status' => 'skipped', 'reason' => 'Cambió un producto, su foto, disponibilidad, texto o configuración. Genera otra vista previa.']);
        } elseif ($simulate) {
            $row->update(['status' => 'simulated', 'reason' => 'Simulación local exitosa. No se contactó a Meta.']);
        } else {
            $entries = $row->items->isNotEmpty() ? $row->items : collect([$row]);
            $photos = [];
            foreach ($entries as $entry) {
                $product = Producto::with('imagenesAdicionales')->find($entry->product_id);
                $photo = $product ? $this->catalog->photo($product) : null;
                if (!$photo) {
                    $row->update(['status' => 'skipped', 'reason' => 'Una fotografía dejó de estar disponible. No se publicó el conjunto.']);
                    return $row->fresh();
                }
                $photos[] = ['path' => $photo['path'], 'caption' => $entry->caption, 'item_id' => $entry->id];
            }
            if (count($photos) === 1 && !trim((string) FacebookPublicationSetting::findOrFail(1)->post_template)) {
                $result = $this->client->publish($photos[0]['path'], $row->caption);
                if (isset($result['facebook_photo_id']) && $row->items->isNotEmpty()) $row->items->first()->update(['facebook_photo_id' => $result['facebook_photo_id']]);
            } else {
                $result = $this->client->publishMany($photos, $row->caption,
                    function ($itemId, $photoId) use ($row) {
                        // Persist each confirmed upload before advancing; crashes never retry this attempt.
                        $row->items()->whereKey($itemId)->update(['facebook_photo_id' => $photoId]);
                    },
                    function () use ($row) { return $this->stillValid($row); }
                );
            }
            if ($result['status'] === 'published') $result['published_at'] = now();
            $row->update($result);
        }
        return $row->fresh();
    }

    private function stillValid(FacebookPublication $row): bool
    {
        $settings = FacebookPublicationSetting::findOrFail(1);
        $slot = FacebookPublicationSlot::find($row->slot_id);
        if (!$slot || ($row->origin === 'scheduled' && (!$settings->enabled || !$slot->enabled))) return false;
        $entries = $row->items->isNotEmpty() ? $row->items : collect([$row]);
        if ($slot->rule === 'manual' && $entries->pluck('product_id')->map(function ($id) { return (int) $id; })->all() !== $slot->productIds()) return false;
        $snapshots = [];
        foreach ($entries as $entry) {
            $product = Producto::with(['imagenesAdicionales', 'Categorias', 'Materiales'])->find($entry->product_id);
            if (!$product || !$this->catalog->matchesRule($product, $slot, $settings)) return false;
            $snapshot = $this->catalog->snapshot($product, $settings);
            if (!$snapshot || !hash_equals($entry->fingerprint, $snapshot['fingerprint'])) return false;
            $snapshots[] = $snapshot;
        }
        $combined = $this->catalog->combine($snapshots, $settings);
        return $combined && hash_equals($row->fingerprint, $combined['fingerprint']);
    }

    private function recentDuplicate(string $fingerprint): bool
    {
        return FacebookPublication::where('status', 'published')->where('fingerprint', $fingerprint)
            ->where('published_at', '>=', now()->subMinutes(15))->exists();
    }

    public function review(int $id, int $userId, ?string $facebookId): void
    {
        DB::transaction(function () use ($id, $userId, $facebookId) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $row = FacebookPublication::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'uncertain' || !$row->reviewAvailableAt() || $row->reviewAvailableAt()->isFuture()) {
                throw ValidationException::withMessages(['review' => 'Espera a que termine el plazo del envío: dos minutos para una foto y ocho para varias.']);
            }
            $row->update([
                'status' => $facebookId ? 'published' : 'not_published', 'facebook_id' => $facebookId,
                'published_at' => $facebookId ? $row->attempted_at : null,
                'reason' => 'Revisión manual por usuario #'.$userId.($facebookId ? ': publicación verificada en Facebook.' : ': confirmó que no se publicó. Sin reintento automático.'),
            ]);
        });
    }
}
