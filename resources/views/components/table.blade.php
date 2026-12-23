<div {{ $attributes->merge(['class' => 'w-full min-w-0 max-w-full overflow-hidden rounded-lg border border-slate-200 bg-white']) }}>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            @isset($head)
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    {{ $head }}
                </thead>
            @endisset
            <tbody class="divide-y divide-slate-100 text-slate-700">
                {{ $slot }}
            </tbody>
            @isset($foot)
                <tfoot class="bg-slate-50 text-sm font-semibold text-slate-900">
                    {{ $foot }}
                </tfoot>
            @endisset
        </table>
    </div>
</div>
