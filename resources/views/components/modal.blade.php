@props([
    'name',
    'title' => null,
])

<div
    id="{{ $name }}"
    data-modal
    class="fixed inset-0 z-50 hidden items-center justify-center p-4"
    aria-hidden="true"
>
    <div data-modal-close class="absolute inset-0 bg-slate-900/50"></div>

    <div {{ $attributes->merge(['class' => 'relative z-10 w-full max-w-lg rounded-lg bg-white shadow-xl']) }}>
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">{{ $title }}</h2>
            <button type="button" data-modal-close class="rounded-md px-2 py-1 text-slate-500 outline-none hover:bg-slate-100 focus:ring-2 focus:ring-teal-500/20" aria-label="Close">
                ✕
            </button>
        </div>

        <div class="px-4 py-4">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex justify-end gap-2 border-t border-slate-200 px-4 py-3">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
