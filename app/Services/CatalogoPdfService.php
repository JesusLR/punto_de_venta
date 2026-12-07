<?php
namespace App\Services;

use App\Producto;
use Barryvdh\DomPDF\Facade\Pdf;

class CatalogoPdfService
{
    public function document($products, bool $showPrices = true)
    {
        $items=collect($products)->map(function ($product) use ($showPrices) {
            $price=$product->cNombreMaterial === 'ORO' && $product->cNombreCategoria !== 'BROQUEL' ? 0 : (float)$product->precio_venta;
            return ['nombre'=>mb_substr(trim(strip_tags((string)$product->descripcion)),0,100),
                'codigo'=>mb_substr((string)$product->codigo_barras,0,70),
                'categoria'=>mb_substr((string)$product->cNombreCategoria,0,50),
                'material'=>mb_substr((string)$product->cNombreMaterial,0,50),
                'section_key'=>json_encode([$product->id_categoria ?? $product->cNombreCategoria,$product->id_material ?? $product->cNombreMaterial]),
                'precio'=>$showPrices ? ($price>=5 ? '$'.number_format($price,2).' MXN' : 'Consultar precio') : null,
                'imagen'=>$this->image($product)];
        });
        $sections=$items->groupBy('section_key')->map(function ($group) {
            return ['categoria'=>$group->first()['categoria'] ?: 'Sin categoría','material'=>$group->first()['material'] ?: 'Sin material',
                'items'=>$group->values(),'pages'=>$group->values()->chunk(6)];
        })->values();
        $indexPages=max(1,(int)ceil($sections->count()/12));
        $nextPage=$indexPages+1;
        $sections=$sections->map(function ($section) use (&$nextPage) {
            $section['start_page']=$nextPage;$nextPage+=$section['pages']->count();return $section;
        });
        return Pdf::loadView('catalogo.pdf',['items'=>$items,'sections'=>$sections,'indexPages'=>$sections->isEmpty() ? collect([collect()]) : $sections->chunk(12),
            'showPrices'=>$showPrices,'generatedAt'=>now()->timezone('America/Mexico_City'),
            'catalogUrl'=>rtrim(config('app.url'),'/').'/api/catalogoProductos'])->setPaper('letter','portrait')
            ->setOptions(['isRemoteEnabled'=>false]);
    }

    private function image(Producto $product): ?string
    {
        $root=realpath(public_path('img/productos'));
        if (!$root) return null;
        foreach (array_merge([$product->img],$product->imagenesAdicionales->pluck('archivo')->all()) as $name) {
            if (!$name || basename($name)!==$name) continue;
            $path=realpath($root.DIRECTORY_SEPARATOR.$name);
            if (!$path || strpos(str_replace('\\','/',$path),str_replace('\\','/',$root).'/')!==0 || !is_readable($path) || filesize($path)>10*1024*1024) continue;
            $info=@getimagesize($path);
            if (!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_GIF],true) || $info[0]*$info[1]>16000000) continue;
            if (function_exists('imagecreatetruecolor')) {
                $source=@imagecreatefromstring(file_get_contents($path));
                if (!$source) continue;
                $scale=min(1,600/$info[0],360/$info[1]);
                $w=max(1,(int)round($info[0]*$scale));$h=max(1,(int)round($info[1]*$scale));
                $thumb=imagecreatetruecolor($w,$h);imagefill($thumb,0,0,imagecolorallocate($thumb,255,255,255));
                imagecopyresampled($thumb,$source,0,0,0,0,$w,$h,$info[0],$info[1]);
                ob_start();imagejpeg($thumb,null,83);$bytes=ob_get_clean();
                imagedestroy($source);imagedestroy($thumb);
                return 'data:image/jpeg;base64,'.base64_encode($bytes);
            }
            return 'data:'.$info['mime'].';base64,'.base64_encode(file_get_contents($path));
        }
        return null;
    }
}
