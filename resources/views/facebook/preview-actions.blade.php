@php
    $allDeliveries=collect([$preview])->merge($preview->deliveries);
    $feedDeliveries=$allDeliveries->filter(function ($row) { return ($row->destination ?: 'feed') === 'feed'; });
    $storyDeliveries=$allDeliveries->where('destination','story');
    $canSend=function ($rows) { return $rows->isNotEmpty() && $rows->every(function ($row) { return $row->status === 'draft' && $row->expires_at && $row->expires_at->isFuture(); }); };
    $targets=[];
    if ($canSend($feedDeliveries)) $targets['feed']='Solo publicación';
    if ($canSend($storyDeliveries)) $targets['story']='Solo historias';
    if (isset($targets['feed'],$targets['story'])) $targets['both']='Publicación e historias';
@endphp
@if(count($targets) && Auth::user()->hasPermission('publish_facebook'))
<div class="filters-container fb-preview-publish p-4">
    <h2 class="h5">¿Qué deseas enviar?</h2>
    <p>Envía la publicación, las historias o ambas. Lo que no selecciones quedará pendiente hasta que venza esta vista previa, el {{ $preview->expires_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }} (CDMX).</p>
    @if($feedDeliveries->isEmpty() || $storyDeliveries->isEmpty())<p class="small text-muted">Para disponer de ambas opciones, elige Publicación e historias en el horario y genera una nueva vista previa.</p>@endif
    <form method="post" action="{{ route('facebook.publish',$preview->id) }}" class="mb-4">
        @csrf<input type="hidden" name="action" value="simulate">
        <p class="small mb-2">Prueba sin publicar (consume únicamente el destino elegido):</p>
        <div class="d-flex flex-wrap" style="gap:10px">@foreach($targets as $target=>$label)<button class="btn-modern btn-primary-modern" type="submit" name="target" value="{{ $target }}">Simular · {{ $label }}</button>@endforeach</div>
    </form>
    @if($ready)
    <form method="post" action="{{ route('facebook.publish',$preview->id) }}">
        @csrf<input type="hidden" name="action" value="live">
        <label for="fb-confirm">Para realizar el envío seleccionado, escribe PUBLICAR</label>
        <input class="form-control mb-3" name="confirmation" id="fb-confirm" pattern="PUBLICAR" required autocomplete="off">
        <div class="d-flex flex-wrap" style="gap:10px">@foreach($targets as $target=>$label)<button class="btn-modern btn-success-modern" type="submit" name="target" value="{{ $target }}"><i class="fab fa-facebook mr-2" aria-hidden="true"></i>{{ $label }}</button>@endforeach</div>
    </form>
    @else<p class="text-muted mb-0">La publicación real está deshabilitada en el servidor. Puedes simular el envío.</p>@endif
</div>
@endif
@if($preview->status !== 'draft')<div class="alert alert-info mt-3">{{ $preview->destinationLabel() }}: {{ \App\FacebookPublication::LABELS[$preview->status] }}. {{ $preview->reason }} @if($preview->facebook_id) ID de Facebook: {{ $preview->facebook_id }}.@endif</div>@endif
