@props([
    'label' => null,
    'name' => null,
    'hint' => null,
    'required' => false,
    'optional' => false,
    'class' => '',
])

<div {{ $attributes->merge(['class' => 'field '.$class]) }}>
    @if ($label)
        <label class="field-label" @if($name) for="{{ $name }}" @endif>
            <span>
                {{ $label }}
                @if ($required)
                    <span class="field-required" aria-hidden="true">*</span>
                @endif
            </span>
            @if ($optional)
                <span class="optional">Optional</span>
            @endif
        </label>
    @endif

    {{ $slot }}

    @if ($hint)
        <p class="field-hint">{{ $hint }}</p>
    @endif

    @if ($name)
        @error($name)
            <p class="field-error">{{ $message }}</p>
        @enderror
    @endif
</div>
