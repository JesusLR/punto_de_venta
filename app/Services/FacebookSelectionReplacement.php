<?php
namespace App\Services;
use App\{FacebookPublicationSlot,FacebookPublicationSetting,Producto};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\{Str,Facades\DB};
use Illuminate\Database\Eloquent\Model;
class FacebookSelectionReplacement
{
    // Call inside the same transaction that creates the replacement. Video copies
    // share this group so returning to an older version cannot repeat a discarded piece.
    public function history(Model $source,array $current): array {
        $group=$source->replacement_group;
        $row=$group ? DB::table('facebook_replacement_histories')->where('id',$group)->lockForUpdate()->first() : null;
        if(!$row) {
            $group=(string)Str::uuid();
            DB::table('facebook_replacement_histories')->insert(['id'=>$group,'product_ids'=>json_encode(array_values(array_unique(array_map('intval',$current)))),'created_at'=>now(),'updated_at'=>now()]);
            $source->update(['replacement_group'=>$group]);
        }
        return ['group'=>$group,'seen'=>array_values(array_unique(array_merge(array_map('intval',$current),$row?array_map('intval',json_decode($row->product_ids,true)):[])))];
    }
    public function remember(string $group,array $ids): void {
        $row=DB::table('facebook_replacement_histories')->where('id',$group)->lockForUpdate()->first();
        $seen=array_values(array_unique(array_merge(json_decode($row->product_ids,true),array_map('intval',$ids))));
        DB::table('facebook_replacement_histories')->where('id',$group)->update(['product_ids'=>json_encode($seen),'updated_at'=>now()]);
    }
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
    public function replace(array $current,array $replace,FacebookPublicationSlot $slot,FacebookPublicationSetting $settings,array $seen=[]): array {
        $current=array_map('intval',$current);$replace=array_values(array_unique(array_map('intval',$replace)));
        if(!$replace || array_diff($replace,$current) || count($current)!==count(array_unique($current))) throw ValidationException::withMessages(['replacement'=>'Marca una o varias piezas de esta selección.']);
        $search=clone $slot;$search->category_ids=$slot->categoryIds();
        if($search->rule==='manual') $search->rule='category';
        $search->product_count=count($replace);$search->excluded_product_ids=array_values(array_unique(array_merge($current,array_map('intval',$seen))));
        $candidates=app(FacebookCatalog::class)->select($search,$settings)['items'] ?? [];
        if(count($candidates)<count($replace)) throw ValidationException::withMessages(['replacement'=>'No quedan suficientes piezas sin mostrar que tengan existencias, foto válida y coincidan con los filtros. Se conserva la selección actual. Marca menos piezas o amplía los filtros.']);
        $newIds=array_column($candidates,'product_id');
        foreach($current as &$id) if(in_array($id,$replace,true)) $id=(int)array_shift($newIds);
        unset($id);
        return $this->snapshot($current,$slot,$settings);
    }
    public function context(FacebookPublicationSlot $slot): string {
        return hash('sha256',json_encode([$slot->rule,$slot->categoryIds(),$slot->materialIds(),$slot->productIds(),$slot->product_count,$slot->destination,$slot->story_count,$slot->editorial_day_id]));
    }
}
