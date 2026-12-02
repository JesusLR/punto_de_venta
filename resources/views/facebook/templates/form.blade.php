@extends('maestra')
@section('titulo', $messageTemplate->exists ? 'Editar plantilla de Facebook' : 'Nueva plantilla de Facebook')
@section('contenido')
<div class="container-fluid px-0 px-md-3">
    <div class="productos-header mb-4"><div><span class="workspace-eyebrow">Plantillas de Facebook</span><h1 class="h3">{{ $messageTemplate->exists ? 'Editar plantilla' : 'Nueva plantilla' }}</h1><p class="mb-0">Prepara tus mensajes para Navidad, regalos, celebraciones o cualquier ocasión.</p></div></div>
    @if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ $messageTemplate->exists ? route('facebook.templates.update',$messageTemplate->id) : route('facebook.templates.store') }}" class="filters-container p-4">@csrf @if($messageTemplate->exists) @method('PUT') @endif
        <div class="row"><div class="col-md-7 mb-3"><label for="template-name">Nombre de la plantilla</label><input class="form-control" id="template-name" name="name" required maxlength="100" value="{{ old('name',$messageTemplate->name) }}" placeholder="Ej. Navidad · detalles para regalar"></div><div class="col-md-5 mb-3"><label for="template-occasion">Ocasión (opcional)</label><input class="form-control" id="template-occasion" name="occasion" maxlength="80" value="{{ old('occasion',$messageTemplate->occasion) }}" placeholder="Navidad, aniversario, cumpleaños…"></div></div>
        <label for="template-main">Texto principal de la publicación</label><textarea class="form-control mb-2" id="template-main" name="post_template" rows="10" maxlength="2000" required>{{ old('post_template',$messageTemplate->post_template) }}</textarea><p class="text-muted small">Mensaje general. Puedes usar <code>{tienda}</code>, <code>{catalogo}</code> y <code>{cantidad}</code>.</p>
        <label for="template-photo">Descripción de cada foto</label><textarea class="form-control mb-2" id="template-photo" name="template" rows="8" maxlength="2000" required>{{ old('template',$messageTemplate->template) }}</textarea><p class="text-muted small">Incluye <code>{descripcion}</code>. También puedes usar <code>{codigo}</code>, <code>{categoria}</code>, <code>{material}</code>, <code>{precio}</code>, <code>{enlace}</code> y <code>{tienda}</code>. El precio respeta la configuración de mostrar u ocultar.</p>
        <p class="text-muted">Guardar aquí conserva la plantilla en tu biblioteca. Para usarla, cárgala en Publicaciones de Facebook, revisa los textos y guarda la configuración. No se activa automáticamente por fecha.</p>
        <div class="d-flex flex-wrap" style="gap:10px"><button class="btn-modern btn-success-modern" type="submit">Guardar plantilla</button><a class="btn-modern btn-primary-modern" href="{{ route('facebook.templates.index') }}">Volver</a></div>
    </form>
</div>
@endsection
