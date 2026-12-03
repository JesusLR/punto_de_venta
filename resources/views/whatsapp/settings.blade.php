@extends('maestra')
@section('titulo', 'Inicio de sesión de WhatsApp')
@section('contenido')
<link rel="stylesheet" href="{{ asset('css/whatsapp-workspace.css') }}?v=1">
<div class="container-fluid px-0 px-md-3 wa-studio" id="whatsappLogin"
     data-list="{{ route('whatsapp.settings.sessions.list') }}"
     data-create="{{ route('whatsapp.settings.sessions.create') }}"
     data-start="{{ route('whatsapp.settings.sessions.start') }}"
     data-stop="{{ route('whatsapp.settings.sessions.stop') }}"
     data-active="{{ route('whatsapp.settings.sessions.active') }}"
     data-qr="{{ url('/whatsapp/settings/sessions') }}">
    <header class="wa-hero"><div><small>COMUNICACIÓN · WHATSAPP</small><h1>Inicio de sesión</h1><p>Conecta el número de tu joyería y comparte comprobantes e historiales con tus clientes.</p></div><span class="wa-hero-icon" aria-hidden="true"><i class="fab fa-whatsapp"></i></span></header>
    <div id="ajaxAlertContainer" role="status" aria-live="polite"></div>
    <div class="row">
        <div class="col-lg-8">
            <div class="wa-panel">
                <div class="wa-panel-header">
                    <div><span class="wa-step">01 / CONEXIÓN</span><h2>Vincular WhatsApp</h2><p>Elige una sesión y escanea el código desde tu teléfono.</p></div>
                    <button type="button" class="btn-modern" id="btnRefreshSession"><i class="fas fa-sync-alt"></i> Actualizar</button>
                </div>
                <div class="wa-panel-body">
                    <label for="sessionSelect" class="font-weight-bold">Sesión de WhatsApp</label>
                    <div class="wa-session-picker mb-2">
                        <select id="sessionSelect" class="form-control"><option value="">Cargando sesiones…</option></select>

                            <button type="button" id="btnSetActiveSession" class="btn-modern btn-primary-modern" disabled>Usar para envíos</button>
                            <button type="button" class="btn-modern" data-toggle="modal" data-target="#modalCreateSession">Nueva sesión</button>
                    </div>
                    <p class="small text-muted mb-4" id="activeSessionBadge">Solo se muestran las sesiones de este sistema.</p>
                    <div class="wa-link-layout">
                        <div class="text-center">
                            <div class="wa-qr-box">
                                <img id="qrImage" alt="Código QR para vincular WhatsApp" style="max-width:230px;width:100%" hidden>
                                <div id="qrMessage" class="text-muted">Selecciona o crea una sesión para comenzar.</div>
                            </div>
                            <span id="statusBadge" class="badge badge-secondary mt-3 px-3 py-2">SIN SESIÓN</span>
                        </div>
                        <div class="wa-link-account">
                            <dl class="wa-account-info">
                                <dt>Teléfono vinculado</dt><dd id="infoPhone">—</dd>
                                <dt>Nombre de WhatsApp</dt><dd id="infoPushName">—</dd>
                            </dl>
                            <button type="button" class="btn-modern btn-success-modern btn-block mb-2" id="btnStartSession" disabled><i class="fas fa-play mr-1"></i> Iniciar sesión / Ver QR</button>
                            <button type="button" class="btn-modern btn-block wa-danger-button" id="btnStopSession" disabled><i class="fas fa-sign-out-alt mr-1"></i> Cerrar sesión</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="wa-panel">
                <div class="wa-panel-body">
                    <div class="wa-panel-header"><div><span class="wa-step">PASO A PASO</span><h2>Conecta tu número</h2><p>Solo necesitas tu teléfono para comenzar.</p></div><span class="wa-panel-icon"><i class="fas fa-mobile-alt" aria-hidden="true"></i></span></div>
                    <ol class="wa-guide">
                        <li class="mb-2">Crea una sesión o selecciona una existente.</li>
                        <li class="mb-2">Pulsa Iniciar sesión para obtener el código QR.</li>
                        <li class="mb-2">En WhatsApp abre Dispositivos vinculados y escanea el código.</li>
                        <li>Pulsa Usar para envíos para elegir el número que enviará los documentos.</li>
                    </ol>
                    <p class="wa-note">Cuando el estado sea Conectado podrás enviar los PDF desde ventas y apartados.</p>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal fade wa-create-modal" id="modalCreateSession" tabindex="-1" role="dialog" aria-labelledby="createSessionTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" id="createSessionForm">
            <div class="modal-header">
                <h5 class="modal-title" id="createSessionTitle">Nueva sesión de WhatsApp</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <label for="newSessionName">Nombre de la sesión</label>
                <input id="newSessionName" class="form-control" placeholder="Ejemplo: sucursal-centro" minlength="3" maxlength="50" pattern="[a-zA-Z0-9-]+" required>
                <small class="form-text text-muted">De 3 a 50 caracteres. Usa letras sin acentos, números y guiones.</small>
                <p id="createSessionError" class="text-danger small mt-2" role="alert"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modern" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-modern btn-success-modern" id="btnSubmitCreateSession">Crear e iniciar</button>
            </div>
        </form>
    </div>
</div>
<script src="{{ asset('js/whatsapp-login.js') }}?v={{ filemtime(public_path('js/whatsapp-login.js')) }}"></script>
@endsection
