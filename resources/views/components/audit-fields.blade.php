@props([
    'record',
])

<div>
    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Created by</dt>
    <dd class="mt-1 text-sm text-slate-900">{{ $record->creator?->name ?? '—' }}</dd>
    <dd class="text-xs text-slate-500">{{ $record->created_at?->toDayDateTimeString() ?? '—' }}</dd>
</div>
@if ($record->auditsUpdatedBy())
    <div>
        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Updated by</dt>
        <dd class="mt-1 text-sm text-slate-900">{{ $record->updater?->name ?? '—' }}</dd>
        <dd class="text-xs text-slate-500">{{ $record->updated_at?->toDayDateTimeString() ?? '—' }}</dd>
    </div>
@endif
