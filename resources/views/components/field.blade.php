@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'autocomplete' => null,
    'required' => true,
])

@php
    $errorId = $name.'-error';
    $hintId = $name.'-hint';
    $describedBy = collect([$hint ? $hintId : null, $errors->has($name) ? $errorId : null])
        ->filter()->implode(' ');
@endphp

<label class="field" for="{{ $name }}">
    <span class="field__label">{{ $label }}</span>

    @if ($hint)
        <span class="field__hint" id="{{ $hintId }}">{{ $hint }}</span>
    @endif

    <input
        class="field__input"
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($name, $value) }}"
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($required) required @endif
        aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes }}
    >

    @error($name)
        <span class="field__error" id="{{ $errorId }}">{{ $message }}</span>
    @enderror
</label>
