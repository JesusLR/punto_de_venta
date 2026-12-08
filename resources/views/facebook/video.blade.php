@extends('maestra')
@section('titulo','Vista previa del video')
@section('contenido')
<link rel="stylesheet" href="{{ asset('css/facebook-publications.css') }}?v=replacement-1">
<div class="container-fluid facebook-module fb-studio">
@include('facebook.feedback')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<header class="fb-hero"><div><span class="fb-eyebrow">TUS PIEZAS EN VIDEO</span><h1>Vista previa del video</h1><p>{{ $video->publication_id ? 'Consulta el resultado del envío en el historial o publica el video desde esta pantalla.' : 'Revisa tu video, descárgalo o publícalo como reel en Facebook.' }}</p></div></header>
<nav class="fb-section-nav"><a href="{{ route('facebook.videos') }}">Volver a videos</a><a href="{{ route('facebook.index') }}">Publicaciones</a></nav>
<section class="fb-panel" id="video-preview" data-status-url="{{ route('facebook.videos.status',$video->id) }}" data-pending="{{ in_array($video->status,['pending','rendering'])?'1':'0' }}" data-publication-status="{{ optional($video->publication)->status }}">
@if($video->publication)<div class="fb-note">Reel · {{ \App\FacebookPublication::LABELS[$video->publication->status] ?? $video->publication->status }}. {{ $video->publication->reason }} @if($video->scheduled_for) Horario: {{ $video->scheduled_for->timezone('America/Mexico_City')->format('d/m/Y H:i') }} CDMX. @endif <a href="{{ route('facebook.index') }}#fb-history">Consultar historial actualizado</a></div>@endif
@if($video->status==='ready')
<div class="row"><div class="col-md-6 text-center"><video controls playsinline preload="metadata" poster="{{ route('facebook.videos.file',[$video->id,'poster'=>1]) }}" style="width:100%;max-width:360px;border-radius:22px;background:#f9f5ec" src="{{ route('facebook.videos.file',$video->id) }}"></video></div><div class="col-md-6"><h2>Tu selección en video</h2><p>El archivo está listo. Comprueba la disponibilidad antes de compartirlo.</p><a class="btn-modern btn-primary-modern" href="{{ route('facebook.videos.file',[$video->id,'download'=>1]) }}"><i class="fas fa-download" aria-hidden="true"></i> Descargar MP4</a>@unless($video->publication_id)<p class="text-muted mt-3">No se ha publicado en Facebook.</p>@endunless</div></div>
@elseif($video->status==='failed')<div class="alert alert-warning" role="alert">{{ $video->error }}</div><a class="btn-modern btn-primary-modern" href="{{ route('facebook.videos') }}">Crear otro video</a>
@else<h2 id="video-state" role="status">{{ $video->status==='pending'?'Video en espera':'Generando tu video…' }}</h2><p>Esta pantalla se actualizará cuando esté listo. Puedes volver más tarde desde Mis videos.</p><p class="text-muted">El servidor procesa los videos mediante el programador de Laravel, una tarea por vez.</p>@endif
@if($video->status==='ready' && Auth::user()->hasPermission('publish_facebook') && $canPublishVideo)
<form method="post" action="{{ route('facebook.videos.publish',$video->id) }}" id="fb-publish-video" class="fb-editor mt-4">@csrf
<h3>Publicar este video en Facebook</h3><p class="text-muted">Se publicará como reel público en tu página configurada. Puedes enviarlo aunque el horario original haya sido omitido o ya haya pasado.</p>
<label for="fb-video-caption">Texto de la publicación</label><textarea class="form-control mb-3" name="caption" id="fb-video-caption" rows="5" maxlength="6000" required>{{ old('caption',$videoCaption) }}</textarea>
<input type="hidden" name="confirmation" value="PUBLICAR"><button type="submit" class="btn-modern btn-success-modern" {{ !$liveReady?'disabled':'' }}><i class="fab fa-facebook-f" aria-hidden="true"></i> Publicar reel ahora</button>
</form>
@endif
<div class="mt-4"><h3>Piezas incluidas</h3><ul>@foreach($video->pieces as $piece)<li>{{ $piece['name'] }} @if($piece['code']) · Ref. {{ $piece['code'] }} @endif</li>@endforeach</ul></div>
@if($video->status==='ready')
<details class="fb-replacement mt-4"><summary>Cambiar imágenes del video</summary><form method="post" action="{{ route('facebook.videos.replace',$video->id) }}" class="mt-3">@csrf
<label for="video-replacement-slot">Filtros del horario para elegir las alternativas</label><select class="form-control mb-3" name="slot_id" id="video-replacement-slot" required><option value="">Selecciona un horario</option>@foreach($replacementSlots as $sourceSlot)<option value="{{ $sourceSlot->id }}" {{ (int)old('slot_id',$video->selection_slot_id ?: optional($video->publication)->slot_id)===(int)$sourceSlot->id?'selected':'' }}>{{ $sourceSlot->time }} · {{ $sourceSlot->rule }}</option>@endforeach</select>
<p class="text-muted">Marca una o varias piezas. Se conservarán las demás y se generará otro MP4 con alternativas que cumplan los filtros, sin repetir las piezas de este video ni las que ya viste en cambios anteriores.</p>
<div class="fb-replacement-grid">@foreach($video->pieces as $piece)<label class="fb-replacement-piece"><input type="checkbox" name="product_ids[]" value="{{ $piece['id'] }}"><img src="{{ asset('img/productos/'.rawurlencode($piece['photo'])) }}" alt="{{ $piece['name'] }}" loading="lazy"><span>{{ $piece['name'] }}</span></label>@endforeach</div>
<p class="small text-muted mt-3">Si el video del calendario todavía no se está enviando, se actualiza su selección pendiente. En los demás casos se crea una copia para revisar y publicar manualmente; el envío original conserva su estado. Se requiere que la generación automática esté activa.</p>
<button type="submit" class="btn-modern btn-primary-modern"><i class="fas fa-random" aria-hidden="true"></i> Cambiar piezas y regenerar video</button>
</form></details>
@endif
</section></div>
<script src="{{ asset('js/facebook-video.js') }}?v=manual-publish-1" defer></script>
@endsection
