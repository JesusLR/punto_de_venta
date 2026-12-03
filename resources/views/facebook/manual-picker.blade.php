<fieldset class="fb-manual-picker mt-3" data-slot="{{ $slot->id }}" data-max-products="{{ \App\FacebookPublicationSlot::MAX_PRODUCTS }}" data-url="{{ route('facebook.products') }}" data-selected="{{ json_encode($manualProducts[$slot->id] ?? []) }}" {{ old('slots.'.$slot->id.'.rule',$slot->rule)==='manual'?'':'hidden disabled' }}>
    <legend class="small font-weight-bold">Productos elegidos</legend>
    <label class="sr-only" for="fb-search-{{ $slot->id }}">Buscar producto por nombre o código</label>
    <input class="form-control fb-product-search" type="search" id="fb-search-{{ $slot->id }}" placeholder="Nombre o código (mínimo 2 letras)" maxlength="100" autocomplete="off">
    <div class="fb-search-status small text-muted mt-2" role="status" aria-live="polite"></div>
    <div class="fb-search-results mt-2" style="max-height:220px;overflow:auto"></div>
    <ol class="fb-picked-products small pl-3 mt-2 mb-0"></ol>
    <p class="small text-muted mt-2 mb-0">Hasta 20 piezas, en el orden en que las agregues. La cantidad se ajusta a tu selección.</p>
</fieldset>
