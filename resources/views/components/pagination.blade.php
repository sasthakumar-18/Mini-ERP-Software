@props([
    'paginator',
])

@if ($paginator->hasPages())
    <div {{ $attributes->merge(['class' => 'pt-2']) }}>
        {{ $paginator->onEachSide(1)->links() }}
    </div>
@endif
