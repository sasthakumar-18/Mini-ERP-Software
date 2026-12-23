@php
    $company = $company ?? null;
@endphp

<div class="grid gap-4 md:grid-cols-2">
    <x-input label="Name" name="name" :value="$company?->name" required />
    <x-input label="Code" name="code" :value="$company?->code" required />
    <x-input label="GSTIN" name="gstin" :value="$company?->gstin" />
    <x-input label="Phone" name="phone" :value="$company?->phone" />
    <x-input label="Email" name="email" type="email" :value="$company?->email" />
    <div class="md:col-span-2">
        <label for="address" class="text-sm font-medium text-slate-700">Address</label>
        <textarea
            id="address"
            name="address"
            rows="3"
            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
        >{{ old('address', $company?->address) }}</textarea>
        @error('address')
            <p class="text-sm text-red-600" data-error-for="address">{{ $message }}</p>
        @enderror
    </div>
</div>
