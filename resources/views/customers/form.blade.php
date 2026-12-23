@php
    $customer = $customer ?? null;
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <x-input label="Name" name="name" :value="$customer?->name" maxlength="150" />
    <x-input label="Email" name="email" type="email" :value="$customer?->email" maxlength="255" />
    <x-input label="Phone" name="phone" :value="$customer?->phone" maxlength="20" />
</div>

<div data-field class="mt-4 flex flex-col gap-1">
    <label for="address" class="text-sm font-medium text-slate-700">Address</label>
    <textarea
        id="address"
        name="address"
        rows="3"
        class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
    >{{ old('address', $customer?->address) }}</textarea>
    @error('address')
        <p class="text-sm text-red-600" data-error-for="address">{{ $message }}</p>
    @enderror
</div>
