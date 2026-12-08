@if(Auth::user()->hasPermission('manage_whatsapp') || Auth::user()->hasPermission('manage_facebook'))
<section class="home-channels" aria-label="WhatsApp y Facebook">
    @if(Auth::user()->hasPermission('manage_whatsapp'))
    <article class="home-channel" data-home-channel="whatsapp" data-url="{{ route('home.whatsapp-status') }}">
        <header><span class="home-channel-icon home-channel-wa"><i class="fab fa-whatsapp" aria-hidden="true"></i></span><div><span class="home-channel-eyebrow">CONEXIÓN PARA ENVÍOS</span><h2>WhatsApp</h2></div><button type="button" class="home-channel-refresh" aria-label="Actualizar estado de WhatsApp" title="Actualizar estado"><i class="fas fa-sync-alt" aria-hidden="true"></i></button></header>
        <div class="home-channel-status" data-channel-state="loading" role="status"><span class="home-channel-dot"></span><strong data-field="label">Consultando sesión…</strong></div>
        <p data-field="detail">Comprobando la conexión con tu sesión de WhatsApp.</p>
        <dl><div><dt>Sesión para envíos</dt><dd data-field="session">—</dd></div><div><dt>Sesiones conectadas</dt><dd data-field="connected">—</dd></div></dl>
        <footer><a class="btn-modern btn-primary-modern" href="{{ route('whatsapp.settings.index') }}"><i class="fas fa-qrcode" aria-hidden="true"></i> Inicio de sesión</a><small data-field="checked">Consulta en curso</small></footer>
    </article>
    @endif
    @if(Auth::user()->hasPermission('manage_facebook'))
    <article class="home-channel" data-home-channel="facebook" data-url="{{ route('home.facebook-status') }}">
        <header><span class="home-channel-icon home-channel-fb"><i class="fab fa-facebook-f" aria-hidden="true"></i></span><div><span class="home-channel-eyebrow">PUBLICACIONES DEL CATÁLOGO</span><h2>Facebook</h2></div><button type="button" class="home-channel-refresh" aria-label="Actualizar estado de Facebook" title="Actualizar estado"><i class="fas fa-sync-alt" aria-hidden="true"></i></button></header>
        <div class="home-channel-status" data-channel-state="loading" role="status"><span class="home-channel-dot"></span><strong data-field="label">Consultando publicaciones…</strong></div>
        <p data-field="detail">Resumen de tu actividad en Facebook.</p>
        <div class="home-channel-totals" aria-label="Envíos confirmados hoy, hora de Ciudad de México"><div><strong data-field="posts">—</strong><span>Publicaciones hoy</span></div><div><strong data-field="stories">—</strong><span>Historias hoy</span></div><div><strong data-field="reels">—</strong><span>Reels hoy</span></div></div>
        <p class="home-channel-last" data-field="last">Último envío: —</p>
        <footer><div class="home-channel-links"><a class="btn-modern btn-primary-modern" href="{{ route('facebook.index') }}">Ver publicaciones</a><a class="home-channel-calendar" href="{{ route('facebook.calendar') }}">Calendario <i class="fas fa-arrow-right" aria-hidden="true"></i></a></div><small data-field="checked">Consulta en curso</small></footer>
    </article>
    @endif
</section>
<script src="{{ asset('js/home-channels.js') }}?v=1" defer></script>
@endif
