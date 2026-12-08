<div class="fb-slot-field fb-slot-destination">
    <label for="fb-destination-{{ $slot->id }}">Dónde publicar</label>
    <select class="form-control" name="slots[{{ $slot->id }}][destination]" id="fb-destination-{{ $slot->id }}">
        @foreach(['feed'=>'Publicación','story'=>'Historias','both'=>'Publicación e historias'] as $value=>$label)
        <option value="{{ $value }}" {{ old('slots.'.$slot->id.'.destination',$slot->destination ?: 'feed') === $value ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>
    <label class="mt-2" for="fb-story-count-{{ $slot->id }}">Máximo de historias</label>
    <input type="number" class="form-control" id="fb-story-count-{{ $slot->id }}" name="slots[{{ $slot->id }}][story_count]" min="1" max="20" required value="{{ old('slots.'.$slot->id.'.story_count',$slot->story_count ?: 3) }}">
    <p class="small text-muted mt-2">Una historia vertical por pieza, hasta este máximo. Se usan las primeras piezas seleccionadas, con foto completa, nombre y precio opcional. El texto principal y la descripción de fotos se usan en publicaciones; las historias llevan el diseño de la joyería.</p>
</div>
