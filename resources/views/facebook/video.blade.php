@extends('maestra')
@section('titulo','Vista previa del video')
@section('contenido')
<link rel="stylesheet" href="{{ asset('css/facebook-publications.css') }}">
<div class="container-fluid facebook-module fb-studio">
<header class="fb-hero"><div><span class="fb-eyebrow">TUS PIEZAS EN VIDEO</span><h1>Vista previa del video</h1><p>{{ $video->publication_id ? 'Video del calendario automático. Consulta el resultado del envío en el historial.' : 'Revísalo y descarga el MP4 para publicarlo manualmente como video o reel.' }}</p></div></header>
<nav class="fb-section-nav"><a href="{{ route('facebook.videos') }}">Volver a videos</a><a href="{{ route('facebook.index') }}">Publicaciones</a></nav>
<section class="fb-panel" id="video-preview" data-status-url="{{ route('facebook.videos.status',$video->id) }}" data-pending="{{ in_array($video->status,['pending','rendering'])?'1':'0' }}">
@if($video->publication)<div class="fb-note">Reel automático · {{ \App\FacebookPublication::LABELS[$video->publication->status] ?? $video->publication->status }}. {{ $video->publication->reason }} @if($video->scheduled_for) Horario: {{ $video->scheduled_for->timezone('America/Mexico_City')->format('d/m/Y H:i') }} CDMX. @endif <a href="{{ route('facebook.index') }}#fb-history">Consultar historial actualizado</a></div>@endif
@if($video->status==='ready')
<div class="row"><div class="col-md-6 text-center"><video controls playsinline preload="metadata" poster="{{ route('facebook.videos.file',[$video->id,'poster'=>1]) }}" style="width:100%;max-width:360px;border-radius:22px;background:#f9f5ec" src="{{ route('facebook.videos.file',$video->id) }}"></video></div><div class="col-md-6"><h2>Tu selección en video</h2><p>El archivo está listo. Comprueba la disponibilidad antes de compartirlo.</p><a class="btn-modern btn-primary-modern" href="{{ route('facebook.videos.file',[$video->id,'download'=>1]) }}"><i class="fas fa-download" aria-hidden="true"></i> Descargar MP4</a>@unless($video->publication_id)<p class="text-muted mt-3">No se ha publicado en Facebook.</p>@endunless</div></div>
@elseif($video->status==='failed')<div class="alert alert-warning" role="alert">{{ $video->error }}</div><a class="btn-modern btn-primary-modern" href="{{ route('facebook.videos') }}">Crear otro video</a>
@else<h2 id="video-state" role="status">{{ $video->status==='pending'?'Video en espera':'Generando tu video…' }}</h2><p>Esta pantalla se actualizará cuando esté listo. Puedes volver más tarde desde Mis videos.</p><p class="text-muted">El servidor procesa los videos mediante el programador de Laravel, una tarea por vez.</p>@endif
<div class="mt-4"><h3>Piezas incluidas</h3><ul>@foreach($video->pieces as $piece)<li>{{ $piece['name'] }} @if($piece['code']) · Ref. {{ $piece['code'] }} @endif</li>@endforeach</ul></div>
</section></div>
<script src="{{ asset('js/facebook-video.js') }}" defer></script>
@endsection
