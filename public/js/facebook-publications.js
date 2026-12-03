(function () {
    'use strict';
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
        var count = row.querySelector('input[type="number"]');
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
                remove.addEventListener('click', function () { selected.splice(index, 1); render(); });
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
                        selected.push(product); render(); status.textContent = 'Pieza agregada. ' + selected.length + ' seleccionada(s).';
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
}());
