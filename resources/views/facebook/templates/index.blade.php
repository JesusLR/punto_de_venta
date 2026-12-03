@extends('maestra')
@section('titulo', 'Plantillas de Facebook')
@section('contenido')
<div class="container-fluid px-0 px-md-3">
    <div class="productos-header mb-4"><div><span class="workspace-eyebrow">Publicaciones de Facebook</span><h1 class="h3">Plantillas para cada ocasión</h1><p class="mb-0">Guarda el mensaje principal y la descripción de las fotos para usarlos cuando lo necesites.</p></div><a class="btn-modern btn-success-modern" href="{{ route('facebook.templates.create') }}"><i class="fas fa-plus" aria-hidden="true"></i>Nueva plantilla</a></div>
    @if(session('mensaje'))<div class="alert alert-success" role="status">{{ session('mensaje') }}</div>@endif
    <p class="text-muted">Las plantillas se cargan desde <a href="{{ route('facebook.index') }}">Publicaciones de Facebook</a>. Crear, editar o eliminar una plantilla no cambia los mensajes que ya tienes configurados ni envía publicaciones.</p>
    <div class="row">@forelse($templates as $template)<div class="col-lg-6 mb-4"><div class="filters-container p-4 h-100">
        <span class="workspace-eyebrow">{{ $template->occasion ?: 'Personalizada' }}</span><h2 class="h5">{{ $template->name }}</h2>
        <details class="my-3"><summary>Ver textos de la plantilla</summary><h3 class="h6 mt-3">Texto principal</h3><div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $template->post_template }}</div><h3 class="h6 mt-4">Descripción de cada foto</h3><div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $template->template }}</div></details>
        <div class="d-flex flex-wrap align-items-center" style="gap:10px"><a class="btn-modern btn-primary-modern" href="{{ route('facebook.templates.edit',$template->id) }}"><i class="far fa-edit" aria-hidden="true"></i>Editar</a><form method="post" action="{{ route('facebook.templates.destroy',$template->id) }}">@csrf @method('DELETE')<button type="submit" class="btn-modern" aria-label="Eliminar plantilla {{ $template->name }}"><i class="far fa-trash-alt" aria-hidden="true"></i>Eliminar plantilla</button></form></div>
    </div></div>@empty<div class="col-12"><div class="alert alert-info">Todavía no tienes plantillas. Crea una para guardar tus textos favoritos.</div></div>@endforelse</div>
    {{ $templates->links() }}
    <a class="btn-modern btn-primary-modern" href="{{ route('facebook.index') }}">Volver a publicaciones</a>
</div>
@endsection
