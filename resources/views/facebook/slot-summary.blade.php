@php
    $ruleNames=['newest'=>'Novedades','category'=>'Del catálogo','unseen'=>'Piezas por redescubrir','varied'=>'Selección variada','mixed'=>'Un poco de todo','expensive'=>'Mayor precio','smart'=>'Novedades y favoritos','manual'=>'Selección manual'];
    $ruleValue=old('slots.'.$slot->id.'.rule',$slot->rule);
    $destinationValue=old('slots.'.$slot->id.'.destination',$slot->destination ?: 'feed');
    $slotEnabled=(bool)old('slots.'.$slot->id.'.enabled',$slot->enabled);
@endphp
<article class="fb-schedule-tile" data-slot-summary="{{ $slot->id }}">
    <div class="fb-tile-top"><span class="fb-tile-icon"><i class="{{ $destinationValue==='story'?'far fa-images':'far fa-image' }}" aria-hidden="true"></i></span><span class="fb-badge {{ $slotEnabled?'fb-badge-success':'fb-badge-neutral' }}" data-summary="enabled">{{ $slotEnabled?'Activo':'Pausado' }}</span></div>
    <div class="fb-tile-time"><span data-summary="time">{{ old('slots.'.$slot->id.'.time',$slot->time) }}</span><small>CDMX</small></div>
    <h3 data-summary="rule">{{ $ruleNames[$ruleValue] ?? $ruleValue }}</h3>
    <p><span data-summary="destination">{{ ['feed'=>'Publicación con fotos','story'=>'Historias','both'=>'Publicación e historias'][$destinationValue] ?? $destinationValue }}</span> · <span data-summary="count">{{ old('slots.'.$slot->id.'.product_count',$slot->product_count ?: 1) }}</span> piezas</p>
    <div class="fb-tile-filters"><span data-summary="categories">{{ count($slot->categoryIds()) ? count($slot->categoryIds()).' categorías' : 'Todas las categorías' }}</span><span data-summary="materials">{{ count($slot->materialIds()) ? count($slot->materialIds()).' materiales' : 'Todos los materiales' }}</span></div>
    <div class="fb-tile-actions"><button type="button" class="btn-modern btn-primary-modern" data-toggle="modal" data-target="#fb-slot-modal-{{ $slot->id }}"><i class="fas fa-sliders-h" aria-hidden="true"></i> Editar horario</button><button type="submit" form="fb-preview-form-{{ $slot->id }}" class="fb-icon-action" title="Ver vista previa de la configuración guardada" aria-label="Vista previa del horario {{ $slot->time }}"><i class="far fa-eye" aria-hidden="true"></i></button></div>
</article>
