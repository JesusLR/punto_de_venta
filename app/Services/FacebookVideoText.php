<?php
namespace App\Services;
class FacebookVideoText
{
    public function caption(array $pieces,?string $introduction=null): string {
        $intro=trim((string)$introduction);
        if($intro==='') $intro="✨ Un detalle para regalar, para celebrar o simplemente para ti.\nDescubre esta selección de ".config('app.name').' y encuentra tu próxima pieza favorita.';
        $intro=strtr($intro,['{tienda}'=>config('app.name'),'{catalogo}'=>url('/api/catalogoProductos'),'{cantidad}'=>(string)count($pieces)]);
        $lines=[];
        foreach($pieces as $piece) {
            $code=preg_replace('/\s+/u',' ',trim((string)($piece['code'] ?? $piece['reference'] ?? '')));
            $name=preg_replace('/\s+/u',' ',trim((string)($piece['name'] ?? $piece['product_name'] ?? '')));
            $lines[]='• '.($code!==''?$code.' — ':'').mb_substr($name,0,350);
        }
        $invitation=app(FacebookConsultation::class)->invitation();
        $link=preg_match('~https://wa\.me/[0-9]+\?text=[^\s]+~u',$invitation,$match)?"\n".$match[0]:'';
        return $intro."\n\n💎 Las piezas de este video:\n".implode("\n",$lines)
            ."\n\n💬 ¿Cuál te gustó más? Escríbenos por WhatsApp con su referencia y con gusto te compartimos los detalles y la disponibilidad.".$link;
    }
}
