(function () {
    'use strict';
    var notice = document.querySelector('[data-facebook-feedback]');
    if (!notice) return;
    if (!window.Swal) { notice.hidden = false; return; }
    var icon = notice.dataset.icon;
    if (['success', 'info', 'warning', 'error'].indexOf(icon) === -1) icon = 'info';
    window.Swal.fire({
        icon: icon,
        title: icon === 'success' ? 'Listo' : 'Resultado',
        text: notice.dataset.message,
        confirmButtonText: 'Entendido',
        buttonsStyling: false,
        customClass: {confirmButton: 'btn-modern btn-success-modern mx-1'}
    });
}());
