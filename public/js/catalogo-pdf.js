(function () {
    'use strict';
    var link=document.getElementById('descargarCatalogoPdf');
    if (!link) return;
    var buttons={confirmButton:'btn-modern btn-success-modern mx-1',cancelButton:'btn-modern mx-1'};
    function group(key,title,allLabel,options) {
        var box=document.createElement('div');box.style.marginBottom='18px';
        var label=document.createElement('label');label.textContent=title;label.htmlFor='pdf-mode-'+key;box.appendChild(label);
        var mode=document.createElement('select');mode.id=label.htmlFor;mode.className='form-control mb-2';
        mode.add(new Option(allLabel,'all'));mode.add(new Option('Elegir algunas opciones','selected'));box.appendChild(mode);
        var list=document.createElement('fieldset');list.hidden=true;list.disabled=true;
        list.style.cssText='max-height:180px;overflow:auto;border:1px solid #e2e8f0;border-radius:10px;padding:10px';
        var legend=document.createElement('legend');legend.className='sr-only';legend.textContent=title;list.appendChild(legend);
        options.forEach(function (option) {
            var row=document.createElement('label');row.style.cssText='display:flex;align-items:center;gap:8px;margin-bottom:8px';
            var checkbox=document.createElement('input');checkbox.type='checkbox';checkbox.value=option.id;
            row.appendChild(checkbox);row.appendChild(document.createTextNode(option.nombre));list.appendChild(row);
        });
        if (!options.length) {var empty=document.createElement('p');empty.textContent='No hay opciones activas.';list.appendChild(empty);}
        mode.addEventListener('change',function () {list.hidden=mode.value==='all';list.disabled=list.hidden;});
        box.appendChild(list);
        return {element:box,mode:mode,values:function () {return Array.from(list.querySelectorAll('input:checked')).map(function (input) {return input.value;});}};
    }
    link.addEventListener('click',async function (event) {
        event.preventDefault();
        if (link.dataset.loading==='1') return;
        link.dataset.loading='1';
        try {
            var response=await fetch(link.dataset.optionsUrl,{credentials:'same-origin',headers:{Accept:'application/json'}});
            if (!response.ok || response.redirected) throw new Error('options');
            var options=await response.json();
            var root=document.createElement('div');root.style.textAlign='left';
            var intro=document.createElement('p');intro.className='text-muted small';intro.textContent='Se incluyen únicamente piezas visibles en el catálogo en línea. Dentro de cada categoría y material aparecen primero las más recientes.';root.appendChild(intro);
            var categories=group('categorias','Categorías','Todas las categorías',options.categorias);
            var materials=group('materiales','Materiales','Todos los materiales',options.materiales);
            root.appendChild(categories.element);root.appendChild(materials.element);
            var priceLabel=document.createElement('label');priceLabel.style.cssText='display:flex;align-items:center;gap:8px';
            var prices=document.createElement('input');prices.type='checkbox';prices.checked=true;
            priceLabel.appendChild(prices);priceLabel.appendChild(document.createTextNode('Mostrar precios en el PDF'));root.appendChild(priceLabel);
            var result=await Swal.fire({title:'Descargar catálogo',html:root,showCancelButton:true,confirmButtonText:'Descargar PDF',cancelButtonText:'Cancelar',buttonsStyling:false,customClass:buttons,
                preConfirm:function () {
                    var categoryIds=categories.values(),materialIds=materials.values();
                    if (categories.mode.value==='selected' && !categoryIds.length) {Swal.showValidationMessage('Selecciona al menos una categoría o elige Todas las categorías.');return false;}
                    if (materials.mode.value==='selected' && !materialIds.length) {Swal.showValidationMessage('Selecciona al menos un material o elige Todos los materiales.');return false;}
                    return {categoryIds:categoryIds,materialIds:materialIds};
                }});
            if (!result.isConfirmed) return;
            var url=new URL(link.href,window.location.origin);
            url.searchParams.set('mostrar_precios',prices.checked?'1':'0');
            url.searchParams.set('categorias_modo',categories.mode.value==='selected'?'elegidas':'todas');
            url.searchParams.set('materiales_modo',materials.mode.value==='selected'?'elegidos':'todos');
            if (categories.mode.value==='selected') result.value.categoryIds.forEach(function (id) {url.searchParams.append('categorias[]',id);});
            if (materials.mode.value==='selected') result.value.materialIds.forEach(function (id) {url.searchParams.append('materiales[]',id);});
            window.location.assign(url.href);
        } catch (error) {
            Swal.fire({icon:'error',title:'No se pudo preparar el catálogo',text:'Actualiza la página y vuelve a intentarlo.',buttonsStyling:false,customClass:buttons});
        } finally {delete link.dataset.loading;}
    });
})();
