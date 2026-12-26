@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'required' => false, 'hint' => null, 'empty' => null, 'rows' => 3, 'col' => null])
@php($id = 'f'.\Illuminate\Support\Str::random(8))
<div @class([$col])>
@if($type === 'checkbox')
    <div class="form-check">
        <input type="hidden" name="{{ $name }}" value="0">
        <input class="form-check-input" type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value) @required($required) {{ $attributes }}>
        <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
    </div>
@else
    <label @class(['form-label', 'req' => $required]) for="{{ $id }}">{{ $label }}</label>
    @if($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" @required($required) {{ $attributes->class('form-select') }}>
            @if($empty !== null)<option value="">{{ $empty }}</option>@endif
            @foreach($options ?? [] as $key => $text)<option value="{{ $key }}" @selected((string) $key === (string) $value && $value !== null)>{{ $text }}</option>@endforeach
            {{ $slot }}
        </select>
    @elseif($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) {{ $attributes->class('form-control') }}>{{ $value }}</textarea>
    @elseif($type === 'file')
        <input id="{{ $id }}" type="file" name="{{ $name }}[]" multiple accept=".png,.jpg,.jpeg,.webp,.pdf,.docx,.xlsx,.txt" @required($required) {{ $attributes->class('form-control') }}>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @required($required) {{ $attributes->class('form-control') }}>
    @endif
@endif
@if($hint)<div class="form-text">{{ $hint }}</div>@endif
</div>
