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
        $settings = app(FacebookTemplateRotation::class)->settings($slot);
        $snapshot = $this->catalog->select($slot, $settings);
        return $this->createBundle([
            'occurrence_key' => 'manual:'.Str::uuid(), 'slot_id' => $slot->id, 'origin' => 'manual',
            'user_id' => $userId, 'status' => $snapshot ? 'draft' : 'skipped',
            'reason' => $snapshot ? null : $this->emptyReason($slot), 'expires_at' => now()->addMinutes(15),
        ] + app(FacebookTemplateRotation::class)->snapshot($settings), $snapshot, $slot, $settings);
    }
    public function replacePreview(int $id,int $userId,array $replace,bool $schedule=false): FacebookPublication
    {
        return DB::transaction(function() use($id,$userId,$replace,$schedule) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $root=FacebookPublication::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($root->origin==='manual' && $root->user_id===$userId && !$root->parent_publication_id,403);
            $rows=FacebookPublication::where(function($q)use($id){$q->whereKey($id)->orWhere('parent_publication_id',$id);})->with('items')->lockForUpdate()->get();
            if($rows->contains(function($r){return $r->status!=='draft' || !$r->expires_at || $r->expires_at->isPast();})) throw ValidationException::withMessages(['replacement'=>'La vista previa venció o ya se utilizó. Genera una nueva antes de cambiar las piezas.']);
            $slot=FacebookPublicationSlot::findOrFail($root->slot_id);
            if($root->editorial_day_id) $slot=app(FacebookEditorialCalendar::class)->apply($slot,\App\FacebookEditorialDay::findOrFail($root->editorial_day_id));
            $ids=$rows->flatMap(function($r){return $r->items->isNotEmpty()?$r->items->pluck('product_id'):[$r->product_id];})->filter()->unique()->values()->all();
            $settings=app(FacebookTemplateRotation::class)->settings($slot,$root);
            $replacement=app(FacebookSelectionReplacement::class);
            $history=$replacement->history($root,$ids);
            $snapshot=$replacement->replace($ids,$replace,$slot,$settings,$history['seen']);
            $newIds=array_map('intval',array_column($snapshot['items'],'product_id'));
            if($schedule) {
                $local=Carbon::now('America/Mexico_City');
                $date=$root->editorial_day_id ? \App\FacebookEditorialDay::findOrFail($root->editorial_day_id)->date->toDateString() : $local->toDateString();
                $due=Carbon::parse($date.' '.$slot->time,'America/Mexico_City');
                if(!$root->editorial_day_id && $due->lte($local)) $due->addDay();
                if($due->lte($local)) throw ValidationException::withMessages(['replacement'=>'El horario de este día ya pasó. Selecciona un día futuro del calendario.']);
                $effective=app(FacebookEditorialCalendar::class)->scheduledSlot(FacebookPublicationSlot::findOrFail($slot->id),$due);
                if(!$effective->enabled || $replacement->context($effective)!==$replacement->context($slot)) throw ValidationException::withMessages(['replacement'=>'El próximo envío tiene otra configuración o preparación manual. Abre la vista previa del día correspondiente en el calendario.']);
                DB::table('facebook_selection_overrides')->updateOrInsert(['occurrence_key'=>'scheduled:'.$slot->id.':'.$due->format('Y-m-d').':'.$slot->time],
                    ['slot_id'=>$slot->id,'user_id'=>$userId,'product_ids'=>json_encode($newIds),'context_hash'=>$replacement->context($slot),'created_at'=>now(),'updated_at'=>now()]);
            }
            $row=$this->createBundle(['occurrence_key'=>'manual:'.Str::uuid(),'slot_id'=>$slot->id,'origin'=>'manual','user_id'=>$userId,
                'status'=>'draft','expires_at'=>now()->addMinutes(15),'replacement_selection'=>$newIds,'replacement_group'=>$history['group']]+app(FacebookTemplateRotation::class)->snapshot($settings),$snapshot,$slot,$settings);
            if($row->status!=='draft') throw ValidationException::withMessages(['replacement'=>'No se pudieron preparar las nuevas imágenes. Se conserva la selección anterior.']);
            $replacement->remember($history['group'],$newIds);
            foreach($rows as $old) $old->update(['expires_at'=>now()->subSecond()]);
            return $row;
        });
    }

    private function createBundle(array $attributes, ?array $snapshot, FacebookPublicationSlot $slot, FacebookPublicationSetting $settings): FacebookPublication
    {
        return DB::transaction(function () use ($attributes,$snapshot,$slot,$settings) {
            $destination=$slot->destination ?: 'feed';
            $attributes += ['requested_destination'=>$destination,'requested_story_count'=>$slot->story_count ?: 3,
                'editorial_day_id'=>$slot->editorial_day_id,
                'selection_ids'=>$slot->rule === 'manual' ? $slot->productIds() : null];
            if (!$snapshot || $destination === 'feed') return $this->createPublication($attributes+['destination'=>$destination === 'story' ? 'story' : 'feed'],$snapshot);
            $root=null; $rows=[];
            if ($destination === 'both') { $root=$this->createPublication($attributes+['destination'=>'feed'],$snapshot); $rows[]=$root; }
            foreach (array_slice($snapshot['items'],0,max(1,min(20,(int)($slot->story_count ?: 3)))) as $item) {
                $storyAttributes=$attributes+['destination'=>'story'];
                if ($root) { $storyAttributes['parent_publication_id']=$root->id; $storyAttributes['occurrence_key']=$attributes['occurrence_key'].':story:'.$item['product_id']; }
                $row=$this->createPublication($storyAttributes,$this->catalog->combine([$item],$settings));
                if (!$root) $root=$row;
                $rows[]=$row;
                try {
                    $product=Producto::with(['imagenesAdicionales','Materiales','Categorias'])->findOrFail($item['product_id']);
                    $photo=$this->catalog->photo($product);
                    if (!$photo) throw new \RuntimeException('Photo unavailable');
                    $row->update(app(FacebookStoryImage::class)->create($photo['path'],$item['product_name'],$this->catalog->priceText($product,$settings),(string)optional($product->Materiales)->cNombreMaterial,(string)$product->codigo_barras));
                } catch (\Throwable $e) {
                    foreach ($rows as $prepared) $prepared->update(['status'=>'skipped','reason'=>'No se pudo preparar la imagen vertical. Revisa PHP GD, permisos de storage y tamaño de la foto (máximo 16 megapíxeles).']);
                    return $root->fresh();
                }
            }
            return $root;
        });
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
        if ($slot->rule === 'newest') return 'No hay productos disponibles que coincidan con los filtros y tengan descripción y foto JPEG/PNG válida.';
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
                if ($current) $current=app(FacebookEditorialCalendar::class)->scheduledSlot($current,$local);
                if (!$current || !$current->enabled || $current->time !== $local->format('H:i')) return null;
                // Reels are prepared ahead of time and dispatched by facebook:reels.
                if ($current->destination === 'reel') return null;
                // A new time is a new occurrence; repeated cron ticks at that time stay idempotent.
                $dailyKey = 'scheduled:'.$current->id.':'.$local->format('Y-m-d');
                $key = $dailyKey.':'.$current->time;
                if (FacebookPublication::where('occurrence_key', $key)->exists()) return null;
                // On upgrade, do not repeat an old-format occurrence from this same minute.
                $legacy = FacebookPublication::where('occurrence_key', $dailyKey)->first();
                if ($legacy && $legacy->created_at
                    && $legacy->created_at->copy()->timezone('America/Mexico_City')->format('Y-m-d H:i') === $local->format('Y-m-d H:i')) return null;
                $reason = null;
                if (!$this->client->ready()) $reason = 'Envío real deshabilitado o configuración del servidor incompleta.';
                elseif (!FacebookPublication::hasFirstManual()) $reason = 'Falta la primera publicación manual confirmada para esta página.';
                $settings = app(FacebookTemplateRotation::class)->settings($current);
                $override=DB::table('facebook_selection_overrides')->where('occurrence_key',$key)->first();
                $snapshot=null;
                if(!$reason && $override) {
                    if(!hash_equals($override->context_hash,app(FacebookSelectionReplacement::class)->context($current))) $reason='Cambió la configuración de la selección guardada para este envío.';
                    else try {$snapshot=app(FacebookSelectionReplacement::class)->snapshot(json_decode($override->product_ids,true),$current,$settings);}
                    catch(ValidationException $e) {$reason='Una pieza de la selección guardada ya no tiene existencias, foto válida o no coincide con los filtros.';}
                } elseif(!$reason) $snapshot=$this->catalog->select($current,$settings);
                $row = $this->createBundle([
                    'occurrence_key' => $key, 'slot_id' => $current->id, 'origin' => 'scheduled',
                    'status' => $snapshot ? 'uncertain' : 'skipped',
                    'reason' => $snapshot ? 'Envío reservado; resultado pendiente. No reintentar.' : ($reason ?: $this->emptyReason($current)),
                    'attempted_at' => $snapshot ? now() : null,
                    'replacement_selection'=>$override ? json_decode($override->product_ids,true) : null,
                ] + app(FacebookTemplateRotation::class)->snapshot($settings), $snapshot, $current, $settings);
                return $snapshot && $row->status === 'uncertain' ? $row->id : null;
            });
            if ($id) { $this->sendBundle($id); $count++; }
        }
        return $count;
    }

    public function publishPreview(int $id, int $userId, bool $simulate, string $target = 'both'): FacebookPublication
    {
        if (!in_array($target,['feed','story','both'],true)) throw ValidationException::withMessages(['preview'=>'Elige un destino válido.']);
        $claimed = DB::transaction(function () use ($id, $userId, $simulate, $target) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $row = FacebookPublication::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($row->user_id !== $userId || $row->origin !== 'manual') abort(403);
            if ($row->parent_publication_id) abort(422,'Publica el lote desde su vista previa principal.');
            $rows=FacebookPublication::where('parent_publication_id',$row->id)->orWhere('id',$row->id)->lockForUpdate()->get();
            if ($target !== 'both') $rows=$rows->filter(function ($entry) use ($target) { return ($entry->destination ?: 'feed') === $target; });
            if ($rows->isEmpty()) throw ValidationException::withMessages(['preview'=>'Este destino no está incluido en la vista previa. Configura Publicación e historias y genera una nueva.']);
            if ($rows->contains(function ($entry) { return $entry->status !== 'draft' || !$entry->expires_at || $entry->expires_at->isPast(); })) {
                throw ValidationException::withMessages(['preview' => 'La vista previa venció o ya se utilizó. Genera otra.']);
            }
            if (!$simulate && !$this->client->ready()) {
                throw ValidationException::withMessages(['preview' => 'El envío real está deshabilitado o incompleto.']);
            }
            foreach ($rows as $entry) $entry->update(['status' => 'uncertain', 'attempted_at' => now(), 'reason' => 'Envío reservado; resultado pendiente. No reintentar.']);
            return ['root'=>$row->id,'ids'=>$rows->pluck('id')->all()];
        });
        return $this->sendBundle($claimed['root'], $simulate, $claimed['ids']);
    }

    private function sendBundle(int $id, bool $simulate = false, ?array $deliveryIds = null): FacebookPublication
    {
        $query=FacebookPublication::where(function ($query) use ($id) { $query->where('parent_publication_id',$id)->orWhere('id',$id); });
        if ($deliveryIds !== null) $query->whereIn('id',$deliveryIds);
        $rows=$query->with('items')->orderBy('id')->get();
        // Check every delivery before the first public request, including stored story assets.
        foreach ($rows as $row) {
            if (!$this->stillValid($row)) {
                foreach ($rows as $entry) $entry->update(['status'=>'skipped','reason'=>'Cambió una pieza o la configuración del lote. Genera otra vista previa.']);
                return FacebookPublication::findOrFail($id);
            }
        }
        $stopped=false;
        foreach ($rows as $row) {
            if ($stopped) { $row->update(['status'=>'skipped','reason'=>'Lote detenido por un envío anterior no confirmado o rechazado. Sin reintento automático.']); continue; }
            $result=$this->send($row->id,$simulate);
            $stopped=!in_array($result->status,['published','simulated'],true);
        }
        return FacebookPublication::findOrFail($id);
    }

    private function send(int $id, bool $simulate = false): FacebookPublication
    {
        $row = FacebookPublication::with('items')->findOrFail($id);
        if (!$this->stillValid($row)) {
            $row->update(['status' => 'skipped', 'reason' => 'Cambió un producto, su foto, disponibilidad, texto o configuración. Genera otra vista previa.']);
        } elseif ($simulate) {
            $row->update(['status' => 'simulated', 'reason' => 'Simulación local exitosa. No se contactó a Meta.']);
        } elseif ($row->destination === 'story') {
            $path=app(FacebookStoryImage::class)->path($row);
            $result=$this->client->publishStory($path,
                function ($photoId) use ($row) { $row->update(['facebook_photo_id'=>$photoId]); $row->items()->update(['facebook_photo_id'=>$photoId]); },
                function () use ($row) { return $this->stillValid($row); });
            if ($result['status'] === 'published') $result['published_at']=now();
            $row->update($result);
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
            if (count($photos) === 1 && !trim((string) ($row->snapshot_template !== null ? $row->snapshot_post_template : FacebookPublicationSetting::findOrFail(1)->post_template))) {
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
        if ($slot && $row->editorial_day_id) {
            $day=\App\FacebookEditorialDay::with('plan')->find($row->editorial_day_id);
            if(!$day || !$day->plan || (int)$day->plan->slot_id!==(int)$slot->id || $day->mode!=='auto'
                || ($row->origin==='scheduled' && !$day->plan->enabled)) return false;
            $slot=app(FacebookEditorialCalendar::class)->apply($slot,$day);
        }
        if (!$slot || ($row->origin === 'scheduled' && (!$settings->enabled || !$slot->enabled))) return false;
        if ($row->requested_destination && ($slot->destination ?: 'feed') !== $row->requested_destination) return false;
        if ($row->requested_destination && $row->requested_destination !== 'feed' && (int)($slot->story_count ?: 3) !== (int)$row->requested_story_count) return false;
        if ($row->destination === 'story' && !app(FacebookStoryImage::class)->path($row)) return false;
        $settings = app(FacebookTemplateRotation::class)->settings($slot, $row);
        $entries = $row->items->isNotEmpty() ? $row->items : collect([$row]);
        if ($slot->rule === 'manual' && ($row->selection_ids ?? $entries->pluck('product_id')->map(function ($id) { return (int) $id; })->all()) !== $slot->productIds()) return false;
        if($row->replacement_selection && $slot->rule==='manual') {$slot=clone $slot;$slot->rule='category';}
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

    public function review(int $id, int $userId, ?string $facebookId): void
    {
        DB::transaction(function () use ($id, $userId, $facebookId) {
            FacebookPublicationSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $row = FacebookPublication::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'uncertain' || !$row->reviewAvailableAt() || $row->reviewAvailableAt()->isFuture()) {
                throw ValidationException::withMessages(['review' => 'Espera a que termine el plazo del envío indicado en el historial antes de revisarlo.']);
            }
            $row->update([
                'status' => $facebookId ? 'published' : 'not_published', 'facebook_id' => $facebookId,
                'published_at' => $facebookId ? $row->attempted_at : null,
                'reason' => 'Revisión manual por usuario #'.$userId.($facebookId ? ': publicación verificada en Facebook.' : ': confirmó que no se publicó. Sin reintento automático.'),
            ]);
        });
    }
}
