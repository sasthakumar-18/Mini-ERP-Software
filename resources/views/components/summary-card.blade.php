@props([
    'title' => null,
])

<section {{ $attributes->merge(['class' => 'rounded-lg border border-slate-200 bg-white shadow-sm']) }}>
    @if ($title || isset($aside) || isset($actions))
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-4 py-3">
            @if ($title)
                <h2 class="text-sm font-semibold text-slate-900">{{ $title }}</h2>
            @endif
            <div class="flex items-center gap-2">
                @isset($aside)
                    <div class="text-right">{{ $aside }}</div>
                @endisset
                @isset($actions)
                    {{ $actions }}
                @endisset
            </div>
        </div>
    @endif

    <div class="p-4">
        {{ $slot }}
    </div>
</section>
