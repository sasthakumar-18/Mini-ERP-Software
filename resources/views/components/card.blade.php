@props([
    'title' => null,
])

<section {{ $attributes->merge(['class' => 'rounded-lg border border-slate-200 bg-white shadow-sm']) }}>
    @if ($title || isset($actions))
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
            @if ($title)
                <h2 class="text-sm font-semibold text-slate-900">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    <div class="p-4">
        {{ $slot }}
    </div>
</section>
