<select id="{{ $field }}" name="{{ $field }}" class="form-select">
    <option value="">Nessun oggetto</option>
    @foreach ($itemGroups as $group => $items)
        <optgroup label="{{ $group }}">
            @foreach ($items as $item)
                <option value="{{ $item->id }}" @selected((string) old($field, $value) === (string) $item->id)>{{ $item->name }} ({{ $slotLabels[$item->slot] ?? $item->slot }}, {{ $item->rarity }})</option>
            @endforeach
        </optgroup>
    @endforeach
</select>
