@extends('maestra')
@section('titulo', 'Publicaciones de Facebook')
@section('contenido')
<link rel="stylesheet" href="{{ asset('css/facebook-publications.css') }}?v=studio-tabs-1">
<div class="container-fluid px-0 px-md-3 facebook-module fb-studio fb-workspace">
    <header class="fb-hero"><div><span class="fb-eyebrow">TU JOYERÍA, LISTA PARA COMPARTIR</span><h1>Publicaciones de Facebook</h1><p>Tus horarios, contenido y resultados, cada uno en su lugar.</p></div><div class="fb-hero-mark" aria-hidden="true"><i class="fab fa-facebook-f"></i><span class="fb-spark">✧</span></div></header>
    @include('facebook.feedback')
    @if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <nav class="fb-workspace-tabs" role="tablist" aria-label="Publicaciones de Facebook">
        <button type="button" id="fb-tab-home" role="tab" aria-controls="fb-home" aria-selected="true" data-fb-tab="fb-home"><i class="fas fa-th-large" aria-hidden="true"></i>Inicio</button>
        <button type="button" id="fb-tab-programming" role="tab" aria-controls="fb-programming" aria-selected="false" tabindex="-1" data-fb-tab="fb-programming"><i class="far fa-calendar-alt" aria-hidden="true"></i>Programación</button>
        <button type="button" id="fb-tab-content" role="tab" aria-controls="fb-content" aria-selected="false" tabindex="-1" data-fb-tab="fb-content"><i class="far fa-images" aria-hidden="true"></i>Contenido</button>
        <button type="button" id="fb-tab-history" role="tab" aria-controls="fb-history-pane" aria-selected="false" tabindex="-1" data-fb-tab="fb-history-pane"><i class="fas fa-history" aria-hidden="true"></i>Historial</button>
    </nav>
    <section id="fb-home" class="fb-workspace-pane" role="tabpanel" aria-labelledby="fb-tab-home" tabindex="0">
        <div class="fb-dashboard-head"><div><span class="fb-eyebrow">DE UN VISTAZO</span><h2>Tu estudio de publicaciones</h2><p>Edita un horario o revisa cómo se verá tu próxima selección.</p></div><span class="fb-badge {{ $settings->enabled?'fb-badge-success':'fb-badge-neutral' }}">Automatización {{ $settings->enabled?'activa':'en pausa' }}</span></div>
        <div class="fb-schedule-grid">@foreach($slots as $slot) @include('facebook.slot-summary') @endforeach</div>
        <div class="fb-dashboard-links">
            <a href="{{ route('facebook.calendar') }}" class="fb-shortcut-card"><span class="fb-shortcut-icon"><i class="far fa-calendar-alt" aria-hidden="true"></i></span><div><h3>Calendario de 4 semanas</h3><p>Organiza publicaciones, historias y reels por día.</p></div><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            <a href="{{ route('facebook.videos') }}" class="fb-shortcut-card"><span class="fb-shortcut-icon"><i class="fas fa-film" aria-hidden="true"></i></span><div><h3>Crear un video</h3><p>Prepara, reproduce y descarga tus videos del catálogo.</p></div><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        <details class="fb-summary-disclosure"><summary>Ver resultados de la semana <i class="fas fa-chevron-down" aria-hidden="true"></i></summary>@include('facebook.automation')</details>
    </section>
    <form method="post" action="{{ route('facebook.save') }}" id="fb-settings-form">@csrf
        <section id="fb-programming" class="fb-workspace-pane" role="tabpanel" aria-labelledby="fb-tab-programming" tabindex="0">
            <div class="fb-dashboard-head"><div><span class="fb-eyebrow">CUÁNDO Y CÓMO COMPARTIR</span><h2>Programación</h2><p>Abre un horario para cambiar las piezas, filtros, mensajes y formato.</p></div><a class="btn-modern" href="{{ route('facebook.calendar') }}"><i class="far fa-calendar-alt" aria-hidden="true"></i> Ver calendario</a></div>
            <section class="fb-panel fb-general-settings"><div><h3>Publicación automática</h3><p>Control general de tus horarios.</p></div><div><label class="sr-only" for="fb-enabled">Publicación automática</label><select class="form-control" id="fb-enabled" name="enabled"><option value="0" {{ !old('enabled',$settings->enabled)?'selected':'' }}>Pausada</option><option value="1" {{ old('enabled',$settings->enabled)?'selected':'' }}>Activa</option></select></div><span class="fb-timezone"><i class="far fa-clock" aria-hidden="true"></i> Ciudad de México</span></section>
            <div class="fb-schedule-grid">@foreach($slots as $slot) @include('facebook.slot-summary') @endforeach</div>
            <details class="fb-help mt-4"><summary>Preferencias generales y reglas de selección</summary><div class="row mt-3"><div class="col-md-6 mb-3"><label for="fb-price">Precio en publicaciones con fotos e historias</label><select class="form-control" id="fb-price" name="show_price"><option value="1" {{ old('show_price',$settings->show_price)?'selected':'' }}>Mostrar precio</option><option value="0" {{ !old('show_price',$settings->show_price)?'selected':'' }}>Ocultar precio</option></select><p class="small text-muted">Los videos siempre se generan sin precios.</p></div><div class="col-md-6 mb-3"><label for="fb-recent-days">Evitar repetir (días)</label><input class="form-control" type="number" min="1" max="365" id="fb-recent-days" name="recent_days" required value="{{ old('recent_days',$settings->recent_days) }}"></div></div><input type="hidden" name="new_days" value="{{ $settings->new_days }}"><p>Recién agregado prioriza las últimas piezas por fecha de alta. Selección variada alterna categorías. Un poco de todo combina variedad y novedades. Mayor precio prioriza las piezas de mayor valor. Novedades + más vendidos + catálogo combina piezas recientes, ventas de los últimos 30 días y piezas sin mostrarse. Selección manual utiliza las piezas que elijas.</p><p>Todas las selecciones respetan existencias, fotos válidas, categorías y materiales. Las reglas automáticas renuevan la selección respecto al día anterior cuando hay alternativas.</p></details>
        </section>
        <section id="fb-content" class="fb-workspace-pane" role="tabpanel" aria-labelledby="fb-tab-content" tabindex="0">
            <div class="fb-dashboard-head"><div><span class="fb-eyebrow">LA VOZ Y EL ESTILO DE TU JOYERÍA</span><h2>Contenido</h2><p>Prepara los mensajes generales y encuentra tus recursos.</p></div></div>
            <div class="fb-dashboard-links"><a class="fb-shortcut-card" href="{{ route('facebook.templates.index') }}"><span class="fb-shortcut-icon"><i class="far fa-comment-alt" aria-hidden="true"></i></span><div><h3>Biblioteca de plantillas</h3><p>Textos para cada ocasión y rotación de mensajes.</p></div><i class="fas fa-arrow-right" aria-hidden="true"></i></a><a class="fb-shortcut-card" href="{{ route('facebook.videos') }}"><span class="fb-shortcut-icon"><i class="fas fa-film" aria-hidden="true"></i></span><div><h3>Mis videos</h3><p>Reproduce, descarga o prepara un nuevo video.</p></div><i class="fas fa-arrow-right" aria-hidden="true"></i></a></div>
            @include('facebook.messages-editor')
        </section>
        @foreach($slots as $slot)
        <div class="modal fade fb-slot-modal" id="fb-slot-modal-{{ $slot->id }}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="fb-slot-modal-title-{{ $slot->id }}" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document"><div class="modal-content">
                <div class="modal-header"><div><span class="fb-eyebrow">CONFIGURACIÓN DEL HORARIO {{ $loop->iteration }}</span><h2 class="modal-title" id="fb-slot-modal-title-{{ $slot->id }}">Elige qué compartir</h2><p>Define las piezas, el formato y los mensajes de este horario.</p></div><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
                <div class="modal-body">@include('facebook.slot-editor')</div>
                <div class="modal-footer"><span class="small text-muted mr-auto">Guardar aplica la configuración completa del módulo.</span><button type="button" class="btn-modern" data-dismiss="modal">Cerrar</button><button type="submit" class="btn-modern btn-success-modern"><i class="fas fa-check" aria-hidden="true"></i> Guardar configuración</button></div>
            </div></div>
        </div>
        @endforeach
    </form>
    <section id="fb-history-pane" class="fb-workspace-pane" role="tabpanel" aria-labelledby="fb-tab-history" tabindex="0">@include('facebook.history')</section>
    <div class="fb-workspace-save"><span id="fb-unsaved-status" role="status" aria-live="polite">Edita un horario o tus mensajes y guarda la configuración.</span><button type="submit" form="fb-settings-form" class="btn-modern btn-success-modern"><i class="fas fa-check" aria-hidden="true"></i> Guardar cambios</button></div>
    @foreach($slots as $slot)<form method="post" action="{{ route('facebook.preview') }}" id="fb-preview-form-{{ $slot->id }}" class="fb-preview-request">@csrf<input type="hidden" name="slot_id" value="{{ $slot->id }}"></form>@endforeach
</div>
<script src="{{ asset('js/facebook-publications.js') }}?v=studio-tabs-1" defer></script>
@endsection
