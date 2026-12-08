(function () {
    'use strict';
    var panel = document.getElementById('video-preview');
    if (!panel || panel.dataset.pending !== '1') return;
    var failures = 0;
    function poll() {
        fetch(panel.dataset.statusUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', cache: 'no-store'})
            .then(function (r) { if (!r.ok) throw new Error('status'); return r.json(); })
            .then(function (data) {
                failures = 0;
                if (data.status === 'ready' || data.status === 'failed') { window.location.reload(); return; }
                document.getElementById('video-state').textContent = data.status === 'rendering' ? 'Generando tu video…' : 'Video en espera';
                setTimeout(poll, 5000);
            }).catch(function () { failures++; if (failures < 6) setTimeout(poll, 10000); });
    }
    setTimeout(poll, 5000);
}());
