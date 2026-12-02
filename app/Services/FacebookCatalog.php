<?php
namespace App\Services;

use App\{Producto, FacebookPublication, FacebookPublicationSetting, FacebookPublicationSlot};
use Illuminate\Support\Facades\DB;

class FacebookCatalog
{
    public const FIELDS = ['descripcion', 'codigo', 'categoria', 'material', 'precio', 'enlace', 'tienda'];
    public const POST_FIELDS = ['tienda', 'catalogo', 'cantidad'];

    private function render(string $template, array $values): string
    {
        $replace = [];
        foreach ($values as $key => $value) $replace['{'.$key.'}'] = $value;
        $lines = explode("\n", str_replace("\r", '', $template));
        foreach ($lines as &$line) {
            if (preg_match('/^[^{}]*\{(categoria|material|precio|codigo)\}[^{}]*$/u', $line, $match) && ($values[$match[1]] ?? '') === '') $line = '';
        }
        unset($line);
        return trim(preg_replace('/\n[\h]*\n(?:[\h]*\n)+/u', "\n\n", strtr(implode("\n", $lines), $replace)));
    }

    public function matchesRule(Producto $product, FacebookPublicationSlot $slot, FacebookPublicationSetting $settings): bool
    {
        if ($slot->categoryIds() && !in_array((int) $product->id_categoria, $slot->categoryIds(), true)) return false;
        if ($slot->materialIds() && !in_array((int) $product->id_material, $slot->materialIds(), true)) return false;
        if ($slot->rule === 'manual') return in_array((int) $product->id, $slot->productIds(), true);
        if ($slot->rule === 'category') return true;
        if ($slot->rule === 'newest') return $product->created_at && $product->created_at->gte(now()->subDays($settings->new_days));
        return in_array($slot->rule, ['unseen', 'varied'], true);
    }

    public function photo(Producto $product): ?array
    {
        $root = realpath(public_path('img/productos'));
        if (!$root) return null;
        $names = array_merge([$product->img], $product->imagenesAdicionales->pluck('archivo')->all());
        foreach ($names as $name) {
            if (!$name || basename($name) !== $name || in_array(strtolower($name), ['logo.jpg', 'logo.png', 'default.jpg', 'default.png'])) continue;
            $path = realpath($root.DIRECTORY_SEPARATOR.$name);
            if (!$path || strpos($path, $root.DIRECTORY_SEPARATOR) !== 0 || !is_file($path) || !is_readable($path)) continue;
            $info = @getimagesize($path);
            if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png']) || filesize($path) > 10 * 1024 * 1024) continue;
            return ['name' => $name, 'path' => $path, 'hash' => hash_file('sha256', $path), 'mime' => $info['mime']];
        }
        return null;
    }

    public function snapshot(Producto $product, FacebookPublicationSetting $settings): ?array
    {
        if (!$product->lActivo || $product->existencia <= 0 || !trim((string) $product->descripcion)) return null;
        $photo = $this->photo($product);
        if (!$photo) return null;
        $category = optional($product->Categorias)->cNombreCategoria;
        $material = optional($product->Materiales)->cNombreMaterial;
        $price = '';
        // Match the public catalogue's existing gold-price policy.
        if ($settings->show_price) {
            $price = $material === 'ORO' && $category !== 'BROQUEL' ? 'Precio: consultar' : 'Precio: $'.number_format((float) $product->precio_venta, 2).' MXN';
        }
        $values = [
            'descripcion' => mb_substr(trim($product->descripcion), 0, 1500),
            'codigo' => (string) $product->codigo_barras,
            'categoria' => (string) $category, 'material' => (string) $material, 'precio' => $price,
            'enlace' => url('/api/catalogoProductos').'?'.http_build_query(['buscar' => $product->descripcion], '', '&', PHP_QUERY_RFC3986),
            'tienda' => config('app.name'),
        ];
        $caption = $this->render($settings->template, $values);
        if (!$caption || mb_strlen($caption) > 6000) return null;
        return [
            'product_id' => $product->id, 'product_name' => mb_substr($product->descripcion, 0, 255),
            'caption' => $caption, 'photo' => $photo['name'],
            'page_id' => (string) config('facebook_publications.page_id'),
            'fingerprint' => hash('sha256', json_encode([$product->id, $caption, $photo['hash'], $photo['name'], config('facebook_publications.page_id'), config('facebook_publications.version')])),
        ];
    }

    public function select(FacebookPublicationSlot $slot, FacebookPublicationSetting $settings): ?array
    {
        if ($slot->rule === 'manual') {
            $items = [];
            if (!$slot->productIds() || count($slot->productIds()) > 10) return null;
            foreach ($slot->productIds() as $id) {
                $product = Producto::with(['imagenesAdicionales', 'Categorias', 'Materiales'])->find($id);
                if (!$product || !$this->matchesRule($product, $slot, $settings) || !$snapshot = $this->snapshot($product, $settings)) return null;
                $items[] = $snapshot;
            }
            return $this->combine($items, $settings);
        }
        $last = FacebookPublication::leftJoin('facebook_publication_items as fi', 'fi.facebook_publication_id', '=', 'facebook_publications.id')
            ->selectRaw('COALESCE(fi.product_id, facebook_publications.product_id) as product_id, MAX(facebook_publications.published_at) as last_posted')
            ->where('facebook_publications.status', 'published')->groupByRaw('COALESCE(fi.product_id, facebook_publications.product_id)');
        $reserved = FacebookPublication::leftJoin('facebook_publication_items as ri', 'ri.facebook_publication_id', '=', 'facebook_publications.id')
            ->where('facebook_publications.status', 'uncertain')
            ->whereRaw('COALESCE(ri.product_id, facebook_publications.product_id) IS NOT NULL')
            ->selectRaw('COALESCE(ri.product_id, facebook_publications.product_id)');
        $query = Producto::query()->with(['imagenesAdicionales', 'Categorias', 'Materiales'])
            ->leftJoinSub($last, 'fb_history', function ($join) { $join->on('productos.id', '=', 'fb_history.product_id'); })
            ->select('productos.*')->where('productos.lActivo', 1)->where('productos.existencia', '>', 0)
            ->whereNotIn('productos.id', $reserved);
        if ($slot->categoryIds()) $query->whereIn('productos.id_categoria', $slot->categoryIds());
        if ($slot->materialIds()) $query->whereIn('productos.id_material', $slot->materialIds());
        if ($slot->rule === 'newest') $query->where('productos.created_at', '>=', now()->subDays($settings->new_days));
        // A soft cooldown: use a recent product only when no other eligible photo exists.
        $query->orderByRaw('CASE WHEN fb_history.last_posted >= ? THEN 1 ELSE 0 END ASC', [now()->subDays($settings->recent_days)->toDateTimeString()]);
        if ($slot->rule === 'newest') $query->orderBy('productos.created_at', 'desc');
        else $query->orderByRaw('CASE WHEN fb_history.last_posted IS NULL THEN 0 ELSE 1 END ASC')->orderBy('fb_history.last_posted');
        $query->orderBy('productos.id', 'desc');
        // Chunking keeps large catalogues bounded; invalid/missing images are skipped.
        $selected = [];
        $limit = max(1, min(10, (int) ($slot->product_count ?: 1)));
        if ($slot->rule === 'varied') return $this->selectVaried($query, $settings, $limit);
        $query->chunk(100, function ($products) use ($settings, $limit, &$selected) {
            foreach ($products as $product) {
                if (!$snapshot = $this->snapshot($product, $settings)) continue;
                $candidate = array_merge($selected, [$snapshot]);
                if (!$this->combine($candidate, $settings)) continue;
                $selected = $candidate;
                if (count($selected) >= $limit) return false;
            }
        });
        return $this->combine($selected, $settings);
    }

    private function selectVaried($query, FacebookPublicationSetting $settings, int $limit): ?array
    {
        $buckets = [[], []];
        $cutoff = now()->subDays($settings->recent_days)->toDateTimeString();
        $query->addSelect('fb_history.last_posted as fb_last_posted')->chunk(100, function ($products) use (&$buckets, $cutoff, $settings, $limit) {
            foreach ($products as $product) {
                $recent = $product->fb_last_posted && $product->fb_last_posted >= $cutoff ? 1 : 0;
                $category = (int) $product->id_categoria;
                if (count($buckets[$recent][$category] ?? []) >= $limit) continue;
                if ($snapshot = $this->snapshot($product, $settings)) $buckets[$recent][$category][] = $snapshot;
            }
        });
        $selected = [];
        // Rotate categories before taking another from the same one. Cooldown has priority.
        foreach ($buckets as $categories) {
            do {
                $remaining = false;
                foreach ($categories as &$items) {
                    if (!$items) continue;
                    $remaining = true;
                    $candidate = array_merge($selected, [array_shift($items)]);
                    if ($this->combine($candidate, $settings)) $selected = $candidate;
                    if (count($selected) >= $limit) return $this->combine($selected, $settings);
                }
                unset($items);
            } while ($remaining);
        }
        return $this->combine($selected, $settings);
    }

    public function combine(array $items, ?FacebookPublicationSetting $settings = null): ?array
    {
        if (!$items) return null;
        $caption = count($items) === 1 ? $items[0]['caption'] : implode("\n\n────────\n\n", array_map(function ($item, $index) {
            return 'Pieza '.($index + 1)."\n".$item['caption'];
        }, $items, array_keys($items)));
        $general = $settings && trim((string) $settings->post_template) !== '';
        if ($general) $caption = $this->render($settings->post_template, [
            'tienda' => config('app.name'), 'catalogo' => url('/api/catalogoProductos'), 'cantidad' => (string) count($items),
        ]);
        if (mb_strlen($caption) > 6000) return null;
        $snapshot = $items[0]; // Preserve the original fields for old history and single-photo publications.
        $snapshot['caption'] = $caption;
        $snapshot['fingerprint'] = count($items) === 1 ? $items[0]['fingerprint'] : hash('sha256', json_encode(array_column($items, 'fingerprint')));
        if ($general) $snapshot['fingerprint'] = hash('sha256', json_encode([$snapshot['fingerprint'], $caption]));
        $snapshot['items'] = $items;
        return $snapshot;
    }
}
