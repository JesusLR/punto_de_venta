@extends('maestra')
@section('titulo','Calendario de Facebook')
@section('contenido')
<link rel="stylesheet" href="{{ asset('css/facebook-publications.css') }}?v=calendar-1">
<div class="container-fluid px-0 px-md-3 fb-studio">
<header class="fb-hero"><div><span class="fb-eyebrow">CONTENIDO CON INTENCIÓN</span><h1>Cuatro semanas para conectar</h1><p>Combina selecciones del catálogo con contenido real de tu negocio.</p></div><div class="fb-hero-mark"><i class="far fa-calendar-alt" aria-hidden="true"></i></div></header>
<nav class="fb-section-nav"><a href="{{ route('facebook.index') }}">Volver a publicaciones</a><a href="{{ route('facebook.templates.index') }}">Editar mensajes y plantillas</a></nav>
@include('facebook.feedback')
@if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<section class="fb-panel"><div class="fb-section-heading"><div><span class="fb-step">PRUEBA DE 28 DÍAS</span><h2>Crear un calendario</h2><p>Se crea en pausa. Las selecciones conservan hora, cantidad, categorías, materiales y precio del horario elegido.</p></div></div>
<form method="post" action="{{ route('facebook.calendar.store') }}">@csrf<div class="row">
<div class="col-md-5 mb-3"><label for="calendar-slot">Horario que seguirá el calendario</label><select class="form-control" id="calendar-slot" name="slot_id" required>@foreach($slots as $slot)<option value="{{ $slot->id }}">Horario {{ $loop->iteration }} · {{ $slot->time }}</option>@endforeach</select></div>
<div class="col-md-4 mb-3"><label for="calendar-start">Fecha de inicio (CDMX)</label><input class="form-control" id="calendar-start" type="date" name="start_date" min="{{ $today }}" value="{{ old('start_date',$today) }}" required></div>
<div class="col-md-3 d-flex align-items-end mb-3"><button class="btn-modern btn-primary-modern" type="submit">Crear cuatro semanas</button></div></div></form>
<p class="small text-muted mb-0">Al activarse, sustituye la selección de ese horario durante el periodo. En días manuales ese horario no publica automáticamente. Los demás horarios conservan su programación. Al terminar o pausar el calendario, vuelve la programación habitual.</p>
</section>
@if($plan)
<section class="fb-panel"><div class="fb-section-heading"><div><span class="fb-step">TU PLAN DE CONTENIDO</span><h2>{{ $plan->name }}</h2><p>{{ $plan->start_date->format('d/m/Y') }} al {{ $plan->end_date->format('d/m/Y') }} · {{ optional($plan->slot)->time }} CDMX · {{ $plan->enabled ? 'Calendario activo' : 'Calendario en pausa' }}</p></div></div>
<form method="get" action="{{ route('facebook.calendar') }}" class="mb-3"><label for="select-plan">Calendarios guardados</label><select class="form-control" id="select-plan" name="plan" onchange="this.form.submit()">@foreach($plans as $saved)<option value="{{ $saved->id }}" {{ $saved->id===$plan->id ? 'selected' : '' }}>{{ $saved->start_date->format('d/m/Y') }} · Horario #{{ $saved->slot_id }} · {{ $saved->enabled ? 'Activo' : 'En pausa' }}</option>@endforeach</select></form>
@if($plan->enabled || Auth::user()->hasPermission('publish_facebook'))<form method="post" action="{{ route('facebook.calendar.state',$plan->id) }}">@csrf<input type="hidden" name="enabled" value="{{ $plan->enabled ? 0 : 1 }}"><button class="btn-modern {{ $plan->enabled ? 'btn-primary-modern' : 'btn-success-modern' }}" type="submit">{{ $plan->enabled ? 'Pausar calendario y usar horario habitual' : 'Activar este calendario' }}</button></form>@endif
<div class="fb-note mt-3">Para envíos automáticos también deben estar activos la publicación automática general y el horario. La vista previa y la simulación no publican en Facebook.</div>
@if(Auth::user()->hasPermission('publish_facebook'))
<form method="post" action="{{ route('facebook.calendar.videos',$plan->id) }}" class="mt-4">@csrf
<h3>Videos de los martes</h3><div class="row"><div class="col-md-6 mb-3"><label for="automatic-videos">Cómo publicar el video</label><select id="automatic-videos" name="automatic_videos" class="form-control"><option value="0" {{ !$plan->automatic_videos?'selected':'' }}>Preparar y subir manualmente</option><option value="1" {{ $plan->automatic_videos?'selected':'' }}>Generar y publicar como reel automáticamente</option></select></div>
<div class="col-md-3 mb-3"><label for="automatic-video-count">Piezas en cada video</label><select id="automatic-video-count" name="video_count" class="form-control">@for($n=3;$n<=6;$n++)<option value="{{ $n }}" {{ $plan->video_count==$n?'selected':'' }}>{{ $n }} piezas</option>@endfor</select></div></div>
<p class="small text-muted">El reel será público en la página de Facebook configurada. Se prepara hasta diez minutos antes y se envía a la hora de este calendario. Usa la selección y los filtros del horario, material y referencia, sin precios. Meta puede tardar en procesarlo. No incluye música.</p>
<button type="submit" class="btn-modern btn-primary-modern">Guardar videos del calendario</button></form>
@endif
</section>
@foreach($plan->days->chunk(7) as $week)
<section class="fb-panel"><div class="fb-section-heading"><div><span class="fb-step">SEMANA {{ $loop->iteration }}</span><h2>{{ $week->first()->date->format('d/m') }} al {{ $week->last()->date->format('d/m') }}</h2></div></div>
<div class="fb-calendar-grid">
@foreach($week as $day)
@php($weekday=[1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo'][$day->date->dayOfWeekIso])
<article class="fb-calendar-day"><div class="fb-calendar-date">{{ $weekday }} · {{ $day->date->format('d/m') }}</div><span class="fb-badge {{ $day->mode==='auto' ? 'fb-badge-success' : 'fb-badge-neutral' }}">{{ $day->mode==='auto' ? ($day->destination==='story' ? 'Historias automáticas' : ($day->destination==='reel' ? 'Reel automático' : 'Publicación automática')) : ($day->completed_at ? 'Tarea completada' : 'Preparación manual') }}</span>
<h3>{{ $day->title }}</h3>
@if($day->mode==='manual')<p class="small text-muted">Prepara contenido real y publícalo manualmente. Este día no realiza envíos automáticos.</p>@if($day->date->dayOfWeekIso===2)<a class="btn-modern btn-primary-modern mb-2" href="{{ route('facebook.videos',['slot_id'=>$plan->slot_id]) }}">Preparar video</a>@endif @endif
@if($day->destination!=='reel')<p class="small">{{ $day->notes }}</p>@else<p class="small">El video se genera y envía automáticamente. Puedes revisar una copia desde Vista previa de este día.</p>@endif
@if($day->mode==='auto')<form method="post" action="{{ route('facebook.calendar.preview',$day->id) }}">@csrf<button class="btn-modern btn-primary-modern" type="submit">Vista previa de este día</button></form>
@if($day->publications->isNotEmpty())<div class="small mt-2">Envíos: @foreach($day->publications->where('status','!=','draft')->groupBy('status') as $status=>$rows)<span>{{ \App\FacebookPublication::LABELS[$status] ?? $status }}: {{ $rows->count() }}. </span>@endforeach</div>@endif
@endif
<details class="mt-3"><summary>Editar preparación</summary><form method="post" action="{{ route('facebook.calendar.day',$day->id) }}" class="mt-2">@csrf
<label for="day-notes-{{ $day->id }}">Notas</label><textarea class="form-control mb-2" id="day-notes-{{ $day->id }}" name="notes" rows="4" maxlength="1500">{{ $day->notes }}</textarea>
@if($day->mode==='auto')<label for="day-template-{{ $day->id }}">Plantilla</label><select class="form-control mb-2" id="day-template-{{ $day->id }}" name="message_template_id"><option value="">Usar textos del horario</option>@foreach($templates as $template)<option value="{{ $template->id }}" {{ $day->message_template_id===$template->id ? 'selected' : '' }}>{{ $template->name }}</option>@endforeach</select>
@else<label><input type="checkbox" name="completed" value="1" {{ $day->completed_at ? 'checked' : '' }}> Ya preparé y publiqué este contenido</label>@endif
<button class="btn-modern btn-success-modern mt-2" type="submit">Guardar</button></form></details>
</article>
@endforeach
</div></section>
@endforeach
@endif
</div>
@endsection
