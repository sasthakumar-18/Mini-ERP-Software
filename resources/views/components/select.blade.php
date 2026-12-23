@props([
    'label' => null,
    'name',
    'options' => [],
    'value' => null,
    'placeholder' => 'Select an option',
])

<div data-field class="flex flex-col gap-1">
    @if ($label)
        <label for="{{ $attributes->get('id', $name) }}" class="text-sm font-medium text-slate-700">{{ $label }}</label>
    @endif

    <select
        name="{{ $name }}"
        id="{{ $attributes->get('id', $name) }}"
        {{ $attributes->except('id')->merge(['class' => 'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20']) }}
    >
        @if ($placeholder)
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) old($name, $value) === (string) $optionValue)>
                {{ $optionLabel }}
            </option>
        @endforeach

        {{ $slot }}
    </select>

    @error($name)
        <p class="text-sm text-red-600" data-error-for="{{ $name }}">{{ $message }}</p>
    @enderror
</div>
