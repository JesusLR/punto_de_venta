<?php
namespace App\Services;

use App\{HomepageSetting, Producto};

class WhatsAppCatalogService
{
    public const CODE_VARIABLE = 'colibriCodigoProducto';

    public function reply(string $code): string
    {
        $code=trim($code);
        if ($code === '' || mb_strlen($code)>100 || preg_match('/[\x00-\x1F\x7F]/u',$code)) return 'Escribe un código válido de hasta 100 caracteres. Por ejemplo: CODIGO ABC123.';
        // Public catalogue only: never expose purchase cost, suppliers, customers or inactive stock.
        $products=Producto::with(['Materiales','Categorias'])->where('codigo_barras',$code)->where('lActivo',1)->where('existencia','>',0)->limit(2)->get();
        if ($products->isEmpty()) return 'No encontré una pieza disponible con el código '.$code.'. Revisa el código o escribe AGENTE para consultar con una persona.';
        if ($products->count()>1) return 'Hay más de una pieza disponible con el código '.$code.'. Escribe AGENTE para identificar la correcta o revisa el catálogo: '.$this->catalogUrl($code);
        $product=$products->first();
        $material=trim((string)optional($product->Materiales)->cNombreMaterial);
        $category=trim((string)optional($product->Categorias)->cNombreCategoria);
        $price=(float)$product->precio_venta<10 ? 'Puede variar' : '$'.number_format((float)$product->precio_venta,2).' MXN';
        if (mb_strtoupper($material)==='ORO' && mb_strtoupper($category)!=='BROQUEL' && (float)$product->precio_venta>=10) $price='Consultar con un asesor';
        $lines=['💍 '.mb_substr(trim(strip_tags((string)$product->descripcion)),0,1200),'Código: '.$code];
        if ($material!=='') $lines[]='Material: '.mb_substr(strip_tags($material),0,150);
        if ($category!=='') $lines[]='Categoría: '.mb_substr(strip_tags($category),0,150);
        $lines[]='Precio: '.$price;
        $lines[]='Disponibilidad: Disponible al momento de la consulta.';
        $lines[]='Ver pieza: '.$this->catalogUrl($code);
        $lines[]='Para confirmar tu compra o resolver dudas, escribe AGENTE.';
        return implode("\n",$lines);
    }

    public function catalogUrl(?string $code = null): string
    {
        return rtrim((string)config('app.url'),'/').'/api/catalogoProductos'.($code !== null ? '?'.http_build_query(['buscar'=>$code],'','&',PHP_QUERY_RFC3986) : '');
    }

    public function variables(): array
    {
        return ['nombreTienda'=>(string)config('app.name'),'catalogoUrl'=>$this->catalogUrl(),
            'horariosTienda'=>HomepageSetting::getValue('store_hours') ?: 'Consulta nuestros horarios con un asesor escribiendo AGENTE.',
            'ubicacionTienda'=>HomepageSetting::getValue('store_address') ?: 'Solicita nuestra ubicación escribiendo AGENTE.',
            'telefonoTienda'=>HomepageSetting::getValue('contact_phone') ?: 'Consulta el contacto con nuestro equipo.'];
    }
}
