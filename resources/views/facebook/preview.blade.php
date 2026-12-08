@extends('maestra')
@section('titulo', 'Vista previa de Facebook')
@section('contenido')
<link rel="stylesheet" href="{{ asset('css/facebook-publications.css') }}?v=replacement-1">
<div class="container-fluid px-0 px-md-3 fb-studio fb-preview-page">
    <header class="fb-hero"><div><span class="fb-eyebrow">ANTES DE COMPARTIR</span><h1>Vista previa de la publicación</h1><p>Revisa cada detalle de tus piezas y el mensaje que recibirán tus clientes.</p><span class="fb-badge fb-status-{{ $preview->status }}">{{ \App\FacebookPublication::LABELS[$preview->status] }}</span></div><div class="fb-hero-mark" aria-hidden="true"><i class="far fa-eye"></i></div></header>
    <nav class="fb-section-nav" aria-label="Navegación de la vista previa"><a href="{{ route('facebook.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>Volver a publicaciones</a><span class="fb-preview-nav-note"><i class="fas fa-lock" aria-hidden="true"></i>Revisar esta pantalla no publica nada</span></nav>
    @include('facebook.feedback', ['feedbackIcon'=>['published'=>'success','simulated'=>'success','failed'=>'error','uncertain'=>'warning','skipped'=>'info'][$preview->status] ?? 'info'])
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    @include('facebook.replacement-picker')
    @include('facebook.story-preview')
    @if($preview->editorial_day_id)
    @php($editorialDay=\App\FacebookEditorialDay::find($preview->editorial_day_id))
    @if($editorialDay)<div class="fb-note">Calendario · {{ $editorialDay->date->format('d/m/Y') }} · {{ $editorialDay->title }}</div>@endif
    @endif
    @if($preview->product_id)
    @if($preview->message_template_id && $preview->destination !== 'story')<div class="fb-note">Plantilla del horario: <strong>{{ optional(\App\FacebookMessageTemplate::find($preview->message_template_id))->name ?: 'Plantilla guardada en esta vista previa' }}</strong>. Estos textos se conservarán para este envío aunque cambie el día.</div>@endif
    <p class="fb-preview-destination">Página de destino: <strong>{{ $preview->page_id ?: 'Pendiente de configurar en el servidor' }}</strong></p>
    @if($preview->destination !== 'story')<div class="fb-preview-gallery-heading"><div><span class="fb-step">LAS PIEZAS ELEGIDAS</span><h2>{{ $preview->items->count() ?: 1 }} producto(s)</h2></div><span>Una foto por pieza · Una sola publicación</span></div>
    @endif<div class="row">@if($preview->destination !== 'story')<div class="col-lg-6 mb-4"><div class="row">@forelse($preview->items as $item)<div class="{{ $preview->items->count()>1 ? 'col-sm-6' : 'col-12' }} mb-3"><div class="filters-container fb-photo-card p-3 h-100"><img src="{{ route('facebook.preview.photo',['id'=>$preview->id,'item'=>$item->id]) }}" alt="{{ $item->product_name }}" style="display:block;width:100%;height:260px;object-fit:contain;border-radius:16px"><p class="small mt-2 mb-2"><strong>Foto {{ $loop->iteration }} · {{ $item->product_name }}</strong></p><div class="small text-muted" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->caption }}</div></div></div>@empty<div class="col-12"><div class="filters-container p-3"><img src="{{ route('facebook.preview.photo',$preview->id) }}" alt="{{ $preview->product_name }}" style="display:block;width:100%;max-height:560px;object-fit:contain;border-radius:16px"></div></div>@endforelse</div></div>@endif<div class="{{ $preview->destination === 'story' ? 'col-12' : 'col-lg-6' }}">@if($preview->destination !== 'story')<div class="filters-container fb-preview-message p-4 mb-4"><span class="fb-step">TU MENSAJE</span><h2 class="h5 mt-2">Texto principal de la publicación</h2><div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $preview->caption }}</div></div>
        @endif
        @include('facebook.preview-actions')
    </div></div>
    @else<div class="alert alert-warning">{{ $preview->reason }}</div>@endif
    <p class="text-muted small mt-4">Una simulación consume solo los destinos elegidos sin contactar a Meta. Genera otra vista previa para publicar esos destinos. Si un intento queda incierto, puedes revisarlo desde el historial. No bloquea otros envíos.</p>
</div>
@endsection
