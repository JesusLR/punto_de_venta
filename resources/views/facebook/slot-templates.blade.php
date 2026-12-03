<div class="fb-slot-field">
    <label>Mensajes de este horario</label>
    <p class="small text-muted">Sin marcar: textos generales. Una plantilla: fija. Varias: rotación diaria en el orden de esta lista; también cambia la descripción de las fotos.</p>
    @php($rotationIds = array_map('intval', (array) old('slots.'.$slot->id.'.template_ids', $slot->template_ids ?? [])))
    <fieldset style="max-height:180px;overflow:auto;border:1px solid #dfe5ed;border-radius:10px;padding:10px">
        <legend class="sr-only">Plantillas del horario {{ $slot->id }}</legend>
        @foreach($messageTemplates as $messageTemplate)
        <label class="d-flex align-items-center mb-2" style="gap:8px"><input type="checkbox" name="slots[{{ $slot->id }}][template_ids][]" value="{{ $messageTemplate->id }}" {{ in_array((int)$messageTemplate->id,$rotationIds,true) ? 'checked' : '' }}>{{ $messageTemplate->name }}</label>
        @endforeach
    </fieldset>
</div>
