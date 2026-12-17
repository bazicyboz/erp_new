@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'disabled' => false])
<label class="field">
    <span>{{ $label }}</span>
    <input type="{{ $type }}" name="{{ $name }}" value="{{ $type === 'password' ? '' : old($name, $value) }}" @disabled($disabled) {{ $attributes }}>
    @if ($hint)<span class="hint">{{ $hint }}</span>@endif
    @error($name)<span class="error">{{ $message }}</span>@enderror
</label>
