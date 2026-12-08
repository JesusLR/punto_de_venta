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
        if ($slot->rule === 'newest') return true;
        return in_array($slot->rule, ['unseen', 'varied', 'mixed', 'expensive', 'smart'], true);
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
        $price = $this->priceText($product, $settings);
        $values = [
            'descripcion' => mb_substr(trim($product->descripcion), 0, 1500),
            'codigo' => (string) $product->codigo_barras,
            'categoria' => (string) $category, 'material' => (string) $material, 'precio' => $price,
            'enlace' => url('/api/catalogoProductos').'?'.http_build_query(['buscar' => $product->descripcion], '', '&', PHP_QUERY_RFC3986),
            'tienda' => config('app.name'),
        ];
        $caption = $this->render($settings->template, $values);
        $reference=trim((string)$product->codigo_barras);
        if ($reference !== '' && strpos($settings->template,'{codigo}')===false) $caption.="\nReferencia: ".$reference;
        $caption.="\n\n".app(FacebookConsultation::class)->invitation($reference ?: null);
        if (!$caption || mb_strlen($caption) > 6000) return null;
        return [
            'product_id' => $product->id, 'product_name' => mb_substr($product->descripcion, 0, 255), 'reference'=>$reference,
            'caption' => $caption, 'photo' => $photo['name'],
            'page_id' => (string) config('facebook_publications.page_id'),
            'fingerprint' => hash('sha256', json_encode([$product->id, $caption, $photo['hash'], $photo['name'], config('facebook_publications.page_id'), config('facebook_publications.version')])),
        ];
    }

    public function priceText(Producto $product, FacebookPublicationSetting $settings): string
    {
        if (!$settings->show_price) return '';
        if ((float)$product->precio_venta < 10) return 'Precio: Puede variar';
        if (optional($product->Materiales)->cNombreMaterial === 'ORO' && optional($product->Categorias)->cNombreCategoria !== 'BROQUEL') return 'Precio: consultar';
        return 'Precio: $'.number_format((float)$product->precio_venta,2).' MXN';
    }

    public function select(FacebookPublicationSlot $slot, FacebookPublicationSetting $settings): ?array
    {
        if ($slot->rule === 'manual') {
            $items = [];
            if (!$slot->productIds() || count($slot->productIds()) > FacebookPublicationSlot::MAX_PRODUCTS) return null;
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
        if ($slot->rule === 'smart') return $this->selectSmart($slot, $settings);
        // Rotate against the last successful publication on an earlier local day.
        $previousIds = $this->previousProductIds($slot);
        if ($previousIds) $query->orderByRaw('CASE WHEN productos.id IN ('.implode(',', array_fill(0, count($previousIds), '?')).') THEN 1 ELSE 0 END', $previousIds);
        if ($slot->rule === 'newest') $query->orderBy('productos.created_at', 'desc');
        elseif ($slot->rule === 'expensive') $query->orderBy('productos.precio_venta', 'desc');
        else {
            // Other automatic rules keep the soft cooldown; newest honors date order strictly.
            $query->orderByRaw('CASE WHEN fb_history.last_posted >= ? THEN 1 ELSE 0 END ASC', [now()->subDays($settings->recent_days)->toDateTimeString()]);
            if ($slot->rule === 'mixed') $query->orderBy('productos.created_at', 'desc');
            else $query->orderByRaw('CASE WHEN fb_history.last_posted IS NULL THEN 0 ELSE 1 END ASC')->orderBy('fb_history.last_posted');
        }
        $query->orderBy('productos.id', 'desc');
        // Chunking keeps large catalogues bounded; invalid/missing images are skipped.
        $selected = [];
        $limit = max(1, min(FacebookPublicationSlot::MAX_PRODUCTS, (int) ($slot->product_count ?: 1)));
        if (in_array($slot->rule, ['varied', 'mixed'], true)) return $this->selectVaried($query, $settings, $limit, $previousIds);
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

    private function selectVaried($query, FacebookPublicationSetting $settings, int $limit, array $previousIds = []): ?array
    {
        $buckets = [[], [], [], []];
        $cutoff = now()->subDays($settings->recent_days)->toDateTimeString();
        $query->addSelect('fb_history.last_posted as fb_last_posted')->chunk(100, function ($products) use (&$buckets, $cutoff, $settings, $limit, $previousIds) {
            foreach ($products as $product) {
                $recent = $product->fb_last_posted && $product->fb_last_posted >= $cutoff ? 1 : 0;
                if (in_array($product->id, $previousIds)) $recent += 2;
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

    private function selectSmart(FacebookPublicationSlot $slot, FacebookPublicationSetting $settings): ?array
    {
        $limit = max(1, min(FacebookPublicationSlot::MAX_PRODUCTS, (int) $slot->product_count));
        $candidates = [];
        foreach (['newest', 'unseen'] as $rule) {
            $part = clone $slot;
            $part->rule = $rule;
            $part->product_count = FacebookPublicationSlot::MAX_PRODUCTS;
            $candidates[$rule] = $this->select($part, $settings)['items'] ?? [];
        }
        // Sales store barcode, not product ID. Only unambiguous catalogue barcodes are ranked.
        $sales = DB::table('productos_vendidos')->join('ventas', 'ventas.id', '=', 'productos_vendidos.id_venta')
            ->where('ventas.created_at', '>=', now()->subDays(30))->where('ventas.created_at', '<=', now())
            ->select('productos_vendidos.codigo_barras')->selectRaw('SUM(productos_vendidos.cantidad) as units')
            ->groupBy('productos_vendidos.codigo_barras');
        $unique = DB::table('productos')->select('codigo_barras')->groupBy('codigo_barras')->havingRaw('COUNT(*) = 1');
        $products = Producto::with(['imagenesAdicionales','Categorias','Materiales'])
            ->joinSub($sales, 'sales', function ($join) { $join->on('productos.codigo_barras', '=', 'sales.codigo_barras'); })
            ->whereIn('productos.codigo_barras', $unique)->where('sales.units', '>', 0)
            ->where('productos.lActivo', 1)->where('productos.existencia', '>', 0)->select('productos.*');
        $reserved = FacebookPublication::leftJoin('facebook_publication_items as reserved_items','reserved_items.facebook_publication_id','=','facebook_publications.id')
            ->where('facebook_publications.status','uncertain')->selectRaw('COALESCE(reserved_items.product_id,facebook_publications.product_id)')
            ->whereRaw('COALESCE(reserved_items.product_id,facebook_publications.product_id) IS NOT NULL');
        $products->whereNotIn('productos.id',$reserved);
        if ($slot->categoryIds()) $products->whereIn('productos.id_categoria', $slot->categoryIds());
        if ($slot->materialIds()) $products->whereIn('productos.id_material', $slot->materialIds());
        $previousIds = $this->previousProductIds($slot);
        if ($previousIds) $products->orderByRaw('CASE WHEN productos.id IN ('.implode(',',array_fill(0,count($previousIds),'?')).') THEN 1 ELSE 0 END',$previousIds);
        $products->orderBy('sales.units','desc')->orderBy('productos.id','desc');
        $best = [];
        $products->chunk(100, function ($rows) use (&$best,$settings) {
            foreach ($rows as $product) {
                if ($snapshot = $this->snapshot($product,$settings)) $best[] = $snapshot;
                if (count($best) >= FacebookPublicationSlot::MAX_PRODUCTS) return false;
            }
        });
        $candidates['best'] = $best;
        $targets = ['newest'=>(int) round($limit*.4),'best'=>(int) round($limit*.3)];
        $targets['unseen'] = $limit-array_sum($targets);
        $selected = [];
        // Fresh alternatives across all groups come before repeating yesterday's pieces.
        foreach ([false,true] as $repeat) {
            foreach ($targets as $group=>$target) {
                $taken=0;
                foreach ($candidates[$group] as $item) {
                    if ($taken >= $target || count($selected) >= $limit) break;
                    if (isset($selected[$item['product_id']]) || in_array($item['product_id'],$previousIds) !== $repeat) continue;
                    $selected[$item['product_id']]=$item; $taken++;
                }
            }
            foreach (array_merge($candidates['unseen'],$candidates['newest'],$best) as $item) {
                if (count($selected) >= $limit) break;
                if (in_array($item['product_id'],$previousIds) === $repeat) $selected[$item['product_id']]=$item;
            }
        }
        return $this->combine(array_values($selected),$settings);
    }

    private function previousProductIds(FacebookPublicationSlot $slot): array
    {
        $day=now()->timezone('America/Mexico_City')->startOfDay()->utc();
        $previous=FacebookPublication::where('slot_id',$slot->id)->where('status','published')->where('published_at','<',$day)
            ->orderBy('published_at','desc')->orderBy('id','desc')->first();
        if (!$previous) return [];
        $rootId=$previous->parent_publication_id ?: $previous->id;
        $group=FacebookPublication::where(function ($query) use ($rootId) { $query->where('id',$rootId)->orWhere('parent_publication_id',$rootId); })
            ->where('status','published')->where('published_at','<',$day)->with('items')->get();
        $ids=[];
        foreach ($group as $row) {
            foreach ($row->items->isNotEmpty() ? $row->items : collect([$row]) as $item) if ($item->product_id) $ids[]=(int)$item->product_id;
        }
        return array_values(array_unique($ids));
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
        if ($general) {
            $references=array_values(array_unique(array_filter(array_column($items,'reference'),function($value) {return $value!=='';})));
            if($references) $caption.="\n\nReferencias de esta selección: ".implode(', ',$references).'.';
            $caption.="\n\n".app(FacebookConsultation::class)->invitation();
        }
        if (mb_strlen($caption) > 6000) return null;
        $snapshot = $items[0]; // Preserve the original fields for old history and single-photo publications.
        unset($snapshot['reference']);
        $snapshot['caption'] = $caption;
        $snapshot['fingerprint'] = count($items) === 1 ? $items[0]['fingerprint'] : hash('sha256', json_encode(array_column($items, 'fingerprint')));
        if ($general) $snapshot['fingerprint'] = hash('sha256', json_encode([$snapshot['fingerprint'], $caption]));
        $snapshot['items'] = $items;
        return $snapshot;
    }
}
