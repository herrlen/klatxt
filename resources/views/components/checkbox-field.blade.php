@props(['name', 'checked' => false])

<div class="check">
    <label class="check__row" for="{{ $name }}">
        <input
            class="check__box"
            id="{{ $name }}"
            name="{{ $name }}"
            type="checkbox"
            value="1"
            @checked(old($name, $checked))
            aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
        >
        <span class="check__label">{{ $slot }}</span>
    </label>

    @error($name)
        <span class="field__error">{{ $message }}</span>
    @enderror
</div>
