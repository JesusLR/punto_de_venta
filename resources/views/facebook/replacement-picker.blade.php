@php
    $replacementRows=collect([$preview])->merge($preview->deliveries);
    $replacementEntries=collect();
    foreach($replacementRows as $replacementRow) foreach($replacementRow->items as $entry) {
        if(!$replacementEntries->has($entry->product_id)) $replacementEntries->put($entry->product_id,['id'=>$entry->product_id,'name'=>$entry->product_name,
            'image'=>$replacementRow->destination==='story'?route('facebook.preview.photo',$replacementRow->id):route('facebook.preview.photo',[$preview->id,'item'=>$entry->id])]);
    }
    $canReplace=$replacementRows->every(function($r){return $r->status==='draft' && $r->expires_at && $r->expires_at->isFuture();});
@endphp
@if($canReplace && $replacementEntries->isNotEmpty())
<details class="fb-panel fb-replacement"><summary>Cambiar una o varias piezas de esta selección</summary>
<form method="post" action="{{ route('facebook.preview.replace',$preview->id) }}" class="mt-3">@csrf
<p class="text-muted">Marca las piezas que deseas sustituir. El sistema elegirá otras con existencias y foto válida, respetando los filtros y la regla del horario, sin repetir las que ya viste en cambios anteriores. Las demás se conservan.</p>
<div class="fb-replacement-grid">@foreach($replacementEntries as $entry)<label class="fb-replacement-piece"><input type="checkbox" name="product_ids[]" value="{{ $entry['id'] }}"><img src="{{ $entry['image'] }}" alt="{{ $entry['name'] }}" loading="lazy"><span>{{ $entry['name'] }}</span></label>@endforeach</div>
@if(Auth::user()->hasPermission('publish_facebook'))<label class="d-block mt-3"><input type="checkbox" name="apply_schedule" value="1"> Usar también esta selección en el próximo envío programado de este horario</label>@endif
<p class="small text-muted mt-2">Sin marcar la opción anterior, el cambio solo afecta a esta vista previa. En selección manual, las alternativas se buscan en las categorías y materiales permitidos.</p>
<button type="submit" class="btn-modern btn-primary-modern mt-2"><i class="fas fa-random" aria-hidden="true"></i> Cambiar piezas seleccionadas</button>
</form></details>
@endif
