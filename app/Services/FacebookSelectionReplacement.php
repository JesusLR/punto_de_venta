<?php
namespace App\Services;
use App\{FacebookPublicationSlot,FacebookPublicationSetting,Producto};
use Illuminate\Validation\ValidationException;
class FacebookSelectionReplacement
{
    public function snapshot(array $ids,FacebookPublicationSlot $slot,FacebookPublicationSetting $settings): array {
        $catalog=app(FacebookCatalog::class);$items=[];$filter=clone $slot;
        if($filter->rule==='manual') $filter->rule='category';
        foreach($ids as $id) {
            $p=Producto::with(['Categorias','Materiales','imagenesAdicionales'])->find($id);
            $item=$p ? $catalog->snapshot($p,$settings) : null;
            if(!$p || !$item || !$catalog->matchesRule($p,$filter,$settings)) throw ValidationException::withMessages(['replacement'=>'Una pieza no tiene existencias, foto válida o ya no coincide con los filtros.']);
            $items[]=$item;
        }
        $snapshot=$catalog->combine($items,$settings);
        if(!$snapshot) throw ValidationException::withMessages(['replacement'=>'No se pudo preparar la selección completa.']);
        return $snapshot;
    }
    public function replace(array $current,array $replace,FacebookPublicationSlot $slot,FacebookPublicationSetting $settings): array {
        $current=array_map('intval',$current);$replace=array_values(array_unique(array_map('intval',$replace)));
        if(!$replace || array_diff($replace,$current) || count($current)!==count(array_unique($current))) throw ValidationException::withMessages(['replacement'=>'Marca una o varias piezas de esta selección.']);
        $search=clone $slot;$search->category_ids=$slot->categoryIds();
        if($search->rule==='manual') $search->rule='category';
        $search->product_count=count($replace);$search->excluded_product_ids=$current;
        $candidates=app(FacebookCatalog::class)->select($search,$settings)['items'] ?? [];
        if(count($candidates)<count($replace)) throw ValidationException::withMessages(['replacement'=>'No hay suficientes piezas diferentes con existencias y foto que coincidan con los filtros. Marca menos piezas o ajusta los filtros del horario.']);
        $newIds=array_column($candidates,'product_id');
        foreach($current as &$id) if(in_array($id,$replace,true)) $id=(int)array_shift($newIds);
        unset($id);
        return $this->snapshot($current,$slot,$settings);
    }
    public function context(FacebookPublicationSlot $slot): string {
        return hash('sha256',json_encode([$slot->rule,$slot->categoryIds(),$slot->materialIds(),$slot->productIds(),$slot->product_count,$slot->destination,$slot->story_count,$slot->editorial_day_id]));
    }
}
