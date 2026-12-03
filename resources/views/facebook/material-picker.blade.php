@php
    $selectedMaterials = array_map('intval', (array) old('slots.'.$slot->id.'.material_ids', $slot->materialIds()));
    $materialMode = old('slots.'.$slot->id.'.material_mode', count($selectedMaterials) ? 'selected' : 'all');
@endphp
<div class="fb-slot-field">
    <label for="fb-material-mode-{{ $slot->id }}">Materiales incluidos</label>
    <select class="form-control mb-2 fb-material-mode" id="fb-material-mode-{{ $slot->id }}" name="slots[{{ $slot->id }}][material_mode]" aria-controls="fb-material-options-{{ $slot->id }}">
        <option value="all" {{ $materialMode==='all'?'selected':'' }}>Todos los materiales</option><option value="selected" {{ $materialMode==='selected'?'selected':'' }}>Elegir uno o varios</option>
    </select>
    <fieldset id="fb-material-options-{{ $slot->id }}" {{ $materialMode==='all'?'hidden disabled':'' }} style="max-height:180px;overflow:auto;border:1px solid #dfe5ed;border-radius:10px;padding:10px">
        <legend class="sr-only">Materiales incluidos</legend>
        @forelse($materials as $material)<label class="d-flex align-items-center mb-2" style="gap:8px"><input type="checkbox" name="slots[{{ $slot->id }}][material_ids][]" value="{{ $material->id }}" {{ in_array((int)$material->id,$selectedMaterials,true)?'checked':'' }}>{{ $material->cNombreMaterial }}</label>@empty<p class="small text-muted mb-0">No hay materiales activos.</p>@endforelse
    </fieldset>
</div>
