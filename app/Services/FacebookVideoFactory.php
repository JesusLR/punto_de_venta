<?php
namespace App\Services;
use App\{FacebookVideo,FacebookPublicationSetting,HomepageSetting,Producto};
use Illuminate\Support\Str;
class FacebookVideoFactory
{
    public function create(array $items,FacebookPublicationSetting $settings,int $userId,array $attributes=[]): FacebookVideo {
        if(!FacebookPublicationSetting::whereKey(1)->value('enabled')) throw \Illuminate\Validation\ValidationException::withMessages(['video'=>'Activa la publicación automática antes de generar un video.']);
        $pieces=[]; $catalog=app(FacebookCatalog::class);
        foreach($items as $item) {
            $p=Producto::with(['Categorias','Materiales','imagenesAdicionales'])->findOrFail($item['product_id']);
            $photo=$catalog->photo($p);
            if(!$photo || !$p->lActivo || $p->existencia<=0) throw new \RuntimeException('Cambió la disponibilidad de una pieza.');
            $pieces[]=['id'=>$p->id,'name'=>$p->descripcion,'code'=>(string)$p->codigo_barras,'material'=>(string)optional($p->Materiales)->cNombreMaterial,
                'price'=>'','photo'=>$photo['name'],'hash'=>$photo['hash']];
        }
        return FacebookVideo::create($attributes+['user_id'=>$userId,'status'=>'pending','directory'=>(string)Str::uuid(),
            'pieces'=>$pieces,'brand'=>mb_substr(config('app.name'),0,100),'phone'=>mb_substr((string)HomepageSetting::getValue('contact_phone',''),0,40)]);
    }
}
