(function () {
    'use strict';
    document.querySelectorAll('[data-home-channel]').forEach(function (card) {
        var button = card.querySelector('.home-channel-refresh');
        var loading = false;
        function text(name, value) { card.querySelector('[data-field="' + name + '"]').textContent = value; }
        async function refresh() {
            if (loading) return;
            loading = true; button.disabled = true;
            var request = new AbortController();
            var timeout = setTimeout(function () { request.abort(); }, 8000);
            try {
                var response = await fetch(card.dataset.url, {signal: request.signal, credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}});
                if (!response.ok || response.redirected) throw new Error('status');
                var data = await response.json();
                if (card.dataset.homeChannel === 'whatsapp') {
                    card.querySelector('[data-channel-state]').dataset.channelState = data.state;
                    text('label', data.label); text('detail', data.detail); text('session', data.state === 'unknown' ? '—' : (data.session || 'Sin seleccionar')); text('connected', data.connected === null ? '—' : data.connected);
                } else {
                    card.querySelector('[data-channel-state]').dataset.channelState = data.enabled ? 'connected' : 'paused';
                    text('label', data.enabled ? 'Publicación automática activa' : 'Publicación automática en pausa');
                    text('detail', data.active_slots + ' horario(s) activos · Hora de Ciudad de México');
                    ['posts', 'stories', 'reels'].forEach(function (field) { text(field, data.today[field]); });
                    text('last', data.last ? 'Último envío: ' + data.last.format + ' · ' + data.last.status + ' · ' + data.last.date : 'Todavía no hay envíos registrados.');
                }
                text('checked', 'Consultado ' + data.checked_at + ' CDMX');
            } catch (error) {
                card.querySelector('[data-channel-state]').dataset.channelState = 'unknown';
                text('label', 'Estado no disponible'); text('detail', 'Puedes volver a consultar con el botón de actualizar.'); text('checked', 'Consulta sin confirmar');
            } finally { clearTimeout(timeout); loading = false; button.disabled = false; }
        }
        button.addEventListener('click', refresh);
        refresh();
        setInterval(function () { if (!document.hidden) refresh(); }, 60000);
    });
}());
