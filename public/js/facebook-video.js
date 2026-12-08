(function () {
    'use strict';
    var panel = document.getElementById('video-preview');
    if (!panel) return;
    var generation = panel.dataset.pending === '1';
    var sending = ['preparing', 'uncertain'].indexOf(panel.dataset.publicationStatus) !== -1;
    if (!generation && !sending) return;
    var failures = 0;
    function poll() {
        fetch(panel.dataset.statusUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', cache: 'no-store'})
            .then(function (r) { if (!r.ok) throw new Error('status'); return r.json(); })
            .then(function (data) {
                failures = 0;
                if ((generation && (data.status === 'ready' || data.status === 'failed')) || (sending && data.publication_status !== panel.dataset.publicationStatus)) { window.location.reload(); return; }
                if (generation) document.getElementById('video-state').textContent = data.status === 'rendering' ? 'Generando tu video…' : 'Video en espera';
                setTimeout(poll, 5000);
            }).catch(function () { failures++; if (failures < 6) setTimeout(poll, 10000); });
    }
    setTimeout(poll, 5000);
}());
(function () {
    'use strict';
    var form = document.getElementById('fb-publish-video');
    if (!form) return;
    var confirming = false;
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (confirming || !form.reportValidity()) return;
        confirming = true;
        var result;
        if (window.Swal) result = await Swal.fire({icon: 'question', title: '¿Publicar este reel?', text: 'Se enviará a tu página de Facebook en la siguiente ejecución del programador.', showCancelButton: true, confirmButtonText: 'Publicar reel', cancelButtonText: 'Cancelar', buttonsStyling: false, customClass: {confirmButton: 'btn-modern btn-success-modern mx-1', cancelButton: 'btn-modern mx-1'}});
        else result = {isConfirmed: window.confirm('¿Publicar este video como reel en tu página de Facebook?')};
        if (!result.isConfirmed) { confirming = false; return; }
        form.querySelector('button[type="submit"]').disabled = true;
        HTMLFormElement.prototype.submit.call(form);
    });
}());
