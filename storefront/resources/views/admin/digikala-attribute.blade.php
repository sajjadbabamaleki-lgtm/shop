<input type="hidden" name="attr_kind[{{ $attribute['id'] }}]" value="{{ $attribute['type'] }}">
@if ($attribute['type'] === 'select' && $attribute['values'])
    <select id="a-{{ $attribute['id'] }}" name="attr[{{ $attribute['id'] }}]">
        <option value="">انتخاب کنید</option>
        @foreach ($attribute['values'] as $id => $text)
            <option value="{{ $id }}" @selected((int) $value === $id)>{{ $text }}</option>
        @endforeach
    </select>
@elseif ($attribute['type'] === 'checkbox' && $attribute['values'])
    <div id="a-{{ $attribute['id'] }}">
        @foreach ($attribute['values'] as $id => $text)
            <label><input type="checkbox" name="attr[{{ $attribute['id'] }}][]" value="{{ $id }}" @checked(in_array($id, (array) $value, true))> {{ $text }}</label>
        @endforeach
    </div>
@else
    <input id="a-{{ $attribute['id'] }}" name="attr[{{ $attribute['id'] }}]" value="{{ is_array($value) ? '' : $value }}">
@endif
