(function () {
    'use strict';
    var workspace = document.querySelector('.fb-workspace');
    var settingsForm = document.getElementById('fb-settings-form');
    var dirty = false;
    if (workspace && settingsForm) {
        var tabs = Array.from(workspace.querySelectorAll('[data-fb-tab]'));
        var panes = Array.from(workspace.querySelectorAll('.fb-workspace-pane'));
        var statusLine = document.getElementById('fb-unsaved-status');
        var aliases = {'fb-history':'fb-history-pane', 'fb-messages':'fb-content', 'fb-preview':'fb-home'};
        function activate(id, remember) {
            id = aliases[id] || id;
            if (!panes.some(function (p) { return p.id === id; })) id = 'fb-home';
            workspace.dataset.activeTab = id;
            panes.forEach(function (pane) { pane.hidden = pane.id !== id; });
            tabs.forEach(function (tab) {
                var active = tab.dataset.fbTab === id;
                tab.setAttribute('aria-selected', String(active)); tab.tabIndex = active ? 0 : -1;
            });
            try { sessionStorage.setItem('facebook-studio-tab', id); } catch (ignored) {}
            if (remember) window.history.replaceState(null, '', '#' + (id === 'fb-history-pane' ? 'fb-history' : id));
        }
        var initial;
        try { initial = sessionStorage.getItem('facebook-studio-tab'); } catch (ignored) {}
        activate(window.location.hash.slice(1) || initial || 'fb-home', false);
        workspace.classList.add('fb-workspace-ready');
        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () { activate(tab.dataset.fbTab, true); });
            tab.addEventListener('keydown', function (event) {
                var next;
                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
                if (event.key === 'Home') next = 0;
                if (event.key === 'End') next = tabs.length - 1;
                if (next === undefined) return;
                event.preventDefault(); activate(tabs[next].dataset.fbTab, true); tabs[next].focus();
            });
        });
        window.addEventListener('hashchange', function () { activate(window.location.hash.slice(1), false); });
        function refreshCards() {
            workspace.querySelectorAll('[data-slot-summary]').forEach(function (card) {
                var id = card.dataset.slotSummary;
                var editor = document.getElementById('fb-slot-modal-' + id);
                if (!editor) return;
                function field(key) { return editor.querySelector('[name="slots[' + id + '][' + key + ']"]'); }
                function text(key, value) { card.querySelector('[data-summary="' + key + '"]').textContent = value; }
                text('time', field('time').value);
                var rule = field('rule'); text('rule', rule.options[rule.selectedIndex].text);
                var dest = field('destination'); text('destination', dest.options[dest.selectedIndex].text);
                text('count', field('product_count').value);
                var enabled = field('enabled').value === '1';
                var badge = card.querySelector('[data-summary="enabled"]');
                badge.textContent = enabled ? 'Activo' : 'Pausado';
                badge.className = 'fb-badge ' + (enabled ? 'fb-badge-success' : 'fb-badge-neutral');
                ['categories', 'materials'].forEach(function (kind) {
                    var prefix = kind === 'categories' ? 'category' : 'material';
                    var mode = field(prefix + '_mode');
                    var count = editor.querySelectorAll('[name="slots[' + id + '][' + prefix + '_ids][]"]:checked').length;
                    text(kind, mode.value === 'all' ? (kind === 'categories' ? 'Todas las categorías' : 'Todos los materiales') : count + (kind === 'categories' ? ' categorías' : ' materiales'));
                });
            });
        }
        function markDirty(event) {
            if (event && (event.target.matches('.fb-product-search') || event.target.id === 'fb-saved-template')) return;
            dirty = true; workspace.classList.add('fb-has-changes');
            statusLine.textContent = 'Tienes cambios sin guardar. La vista previa utiliza la configuración guardada.';
            refreshCards();
        }
        settingsForm.addEventListener('input', markDirty);
        settingsForm.addEventListener('change', markDirty);
        workspace.querySelectorAll('.fb-preview-request').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!dirty) return;
                event.preventDefault(); statusLine.textContent = 'Guarda los cambios antes de generar una vista previa.';
                statusLine.scrollIntoView({block: 'center'});
            });
        });
        var revealingValidation = false;
        settingsForm.addEventListener('invalid', function (event) {
            event.preventDefault();
            if (revealingValidation) return;
            revealingValidation = true;
            var target = settingsForm.querySelector('input:invalid,select:invalid,textarea:invalid');
            if (!target) { revealingValidation = false; return; }
            var parent = target.parentElement;
            while (parent && parent !== settingsForm) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
            var pane = target.closest('.fb-workspace-pane');
            if (pane) activate(pane.id, true);
            statusLine.textContent = 'Revisa los campos de configuración: ' + target.validationMessage;
            var modal = target.closest('.fb-slot-modal');
            function focus() { target.focus(); revealingValidation = false; }
            if (modal && window.jQuery) {
                var current = window.jQuery('.fb-slot-modal.show').not(modal);
                function open() {
                    if (modal.classList.contains('show')) { focus(); return; }
                    window.jQuery(modal).one('shown.bs.modal', focus).modal('show');
                }
                if (current.length) current.one('hidden.bs.modal', open).modal('hide'); else open();
            } else if (window.jQuery && window.jQuery('.fb-slot-modal.show').length) {
                window.jQuery('.fb-slot-modal.show').one('hidden.bs.modal', focus).modal('hide');
            } else focus();
        }, true);
        settingsForm.addEventListener('submit', function () {
            var button = tabs.find(function (tab) { return tab.getAttribute('aria-selected') === 'true'; });
            if (button) try { sessionStorage.setItem('facebook-studio-tab', button.dataset.fbTab); } catch (ignored) {}
        });
        settingsForm.addEventListener('fb:updated', refreshCards);
        refreshCards();
    }
    var historyRequest;
    async function loadHistory(url) {
        var panel = document.getElementById('fb-history');
        if (!panel) return;
        if (historyRequest) historyRequest.abort();
        var current = new AbortController(); historyRequest = current;
        panel.setAttribute('aria-busy', 'true');
        var error = panel.querySelector('.fb-history-error'); error.hidden = true;
        try {
            var response = await fetch(url, { signal: current.signal, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
            if (!response.ok || response.redirected) throw new Error('history');
            var html = await response.text();
            if (historyRequest !== current) return;
            var updated = new DOMParser().parseFromString(html, 'text/html').getElementById('fb-history');
            if (!updated) throw new Error('history');
            panel.replaceWith(updated);
        } catch (failure) {
            if (failure.name !== 'AbortError' && historyRequest === current) { error.textContent = 'No se pudo actualizar el historial. Vuelve a intentarlo.'; error.hidden = false; }
        } finally {
            if (historyRequest === current) panel.removeAttribute('aria-busy');
        }
    }
    document.addEventListener('click', function (event) {
        var link = event.target.closest('#fb-history .pagination a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        event.preventDefault(); loadHistory(link.href);
    });
    document.addEventListener('change', function (event) {
        if (event.target.id !== 'fb-history-size') return;
        var url = new URL(event.target.form.action, window.location.href);
        url.searchParams.set('history_per_page', event.target.value);
        loadHistory(url.toString());
    });
    var templateSelect = document.getElementById('fb-saved-template');
    var loadTemplate = document.getElementById('fb-load-template');
    if (templateSelect && loadTemplate) {
        var templateRequest;
        var templateStatus = document.getElementById('fb-template-status');
        templateSelect.addEventListener('change', function () {
            if (templateRequest) templateRequest.abort();
            templateStatus.textContent = '';
            loadTemplate.disabled = !templateSelect.value;
        });
        loadTemplate.addEventListener('click', async function () {
            if (!templateSelect.value) return;
            if (templateRequest) templateRequest.abort();
            var currentTemplateRequest = new AbortController();
            templateRequest = currentTemplateRequest;
            var templateUrl = templateSelect.value;
            loadTemplate.disabled = true;
            templateStatus.textContent = 'Cargando plantilla…';
            try {
                var response = await fetch(templateUrl, { signal: currentTemplateRequest.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('template');
                var template = await response.json();
                if (templateRequest !== currentTemplateRequest || templateSelect.value !== templateUrl) return;
                document.getElementById('fb-post-template').value = template.post_template;
                document.getElementById('fb-template').value = template.template;
                document.getElementById('fb-template').dispatchEvent(new Event('input', {bubbles: true}));
                templateStatus.textContent = 'Plantilla cargada. Revisa los textos y guarda la configuración antes de generar una vista previa.';
            } catch (error) {
                if (error.name !== 'AbortError' && templateRequest === currentTemplateRequest) templateStatus.textContent = 'No se pudo cargar la plantilla. Vuelve a intentar.';
            } finally {
                if (templateRequest === currentTemplateRequest) loadTemplate.disabled = !templateSelect.value;
            }
        });
    }
    document.querySelectorAll('.fb-manual-picker').forEach(function (picker) {
        var row = picker.closest('.fb-slot-card') || picker.closest('tr');
        var rule = row.querySelector('.fb-selection-rule');
        var mode = row.querySelector('.fb-category-mode');
        var categories = document.getElementById(mode.getAttribute('aria-controls'));
        var materialMode = row.querySelector('.fb-material-mode');
        var materials = materialMode ? document.getElementById(materialMode.getAttribute('aria-controls')) : null;
        var count = row.querySelector('.fb-product-count');
        var automaticCount = count.value;
        var input = picker.querySelector('.fb-product-search');
        var status = picker.querySelector('.fb-search-status');
        var results = picker.querySelector('.fb-search-results');
        var list = picker.querySelector('.fb-picked-products');
        var selected = JSON.parse(picker.dataset.selected || '[]');
        var maxProducts = Number(picker.dataset.maxProducts) || 20;
        var timer, request;
        function render() {
            list.textContent = '';
            selected.forEach(function (product, index) {
                var li = document.createElement('li');
                var hidden = document.createElement('input');
                hidden.type = 'hidden'; hidden.name = 'slots[' + picker.dataset.slot + '][product_ids][]'; hidden.value = product.id;
                li.appendChild(hidden);
                li.appendChild(document.createTextNode(product.label + ' '));
                var remove = document.createElement('button');
                remove.type = 'button'; remove.className = 'btn btn-sm btn-outline-danger my-1'; remove.textContent = 'Quitar';
                remove.setAttribute('aria-label', 'Quitar ' + product.label);
                remove.addEventListener('click', function () { selected.splice(index, 1); render(); picker.dispatchEvent(new Event('change', {bubbles: true})); });
                li.appendChild(remove); list.appendChild(li);
            });
            if (rule.value === 'manual') count.value = selected.length || 1;
        }
        function updateRule() {
            var manual = rule.value === 'manual';
            if (manual && !count.readOnly) automaticCount = count.value;
            if (!manual && count.readOnly) count.value = automaticCount;
            picker.hidden = !manual; picker.disabled = !manual; count.readOnly = manual;
            render();
        }
        function updateCategories() {
            categories.hidden = mode.value === 'all'; categories.disabled = mode.value === 'all';
            if (materials) { materials.hidden = materialMode.value === 'all'; materials.disabled = materialMode.value === 'all'; }
            if (request) request.abort();
            results.textContent = ''; status.textContent = '';
        }
        async function search() {
            var query = input.value.trim();
            if (request) request.abort();
            results.textContent = '';
            if (query.length < 2) { status.textContent = ''; return; }
            request = new AbortController();
            var current = request;
            var url = new URL(picker.dataset.url, window.location.href);
            url.searchParams.set('q', query);
            if (mode.value === 'selected') categories.querySelectorAll('input:checked').forEach(function (category) { url.searchParams.append('category_ids[]', category.value); });
            if (materialMode && materialMode.value === 'selected') materials.querySelectorAll('input:checked').forEach(function (material) { url.searchParams.append('material_ids[]', material.value); });
            status.textContent = 'Buscando piezas con existencias y foto…';
            try {
                var response = await fetch(url.toString(), { signal: current.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('search');
                var data = await response.json();
                if (request !== current) return;
                status.textContent = data.products.length ? 'Agrega las piezas que quieres publicar.' : 'No hay piezas elegibles para esta búsqueda.';
                data.products.forEach(function (product) {
                    var button = document.createElement('button');
                    button.type = 'button'; button.className = 'btn-modern btn-primary-modern mb-2 w-100 text-left';
                    button.style.whiteSpace = 'normal'; button.textContent = product.label + ' · Existencias: ' + product.stock;
                    button.addEventListener('click', function () {
                        if (selected.some(function (item) { return Number(item.id) === Number(product.id); })) { status.textContent = 'Esa pieza ya está incluida.'; return; }
                        if (selected.length >= maxProducts) { status.textContent = 'Puedes incluir hasta ' + maxProducts + ' piezas.'; return; }
                        selected.push(product); render(); picker.dispatchEvent(new Event('change', {bubbles: true})); status.textContent = 'Pieza agregada. ' + selected.length + ' seleccionada(s).';
                    });
                    results.appendChild(button);
                });
            } catch (error) {
                if (error.name !== 'AbortError' && request === current) status.textContent = 'No se pudieron consultar los productos. Vuelve a intentar.';
            }
        }
        input.addEventListener('input', function () { clearTimeout(timer); if (request) request.abort(); timer = setTimeout(search, 300); });
        rule.addEventListener('change', updateRule);
        mode.addEventListener('change', updateCategories);
        categories.addEventListener('change', updateCategories);
        if (materialMode) { materialMode.addEventListener('change', updateCategories); materials.addEventListener('change', updateCategories); }
        updateCategories(); updateRule();
    });
    if (settingsForm) settingsForm.dispatchEvent(new Event('fb:updated'));
}());
