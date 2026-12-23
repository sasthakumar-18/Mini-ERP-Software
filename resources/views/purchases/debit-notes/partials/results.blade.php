@php
    $columns = [
        ['key' => 'note_date', 'label' => 'Date', 'sortable' => true],
        ['key' => 'status', 'label' => 'Status', 'sortable' => true],
        ['key' => 'note_number', 'label' => 'Note No', 'sortable' => true],
        ['key' => 'invoice_number', 'label' => 'Purchase invoice', 'sortable' => true],
        ['key' => 'vendor_name', 'label' => 'Party name', 'sortable' => true],
        ['key' => 'total', 'label' => 'Total', 'sortable' => true, 'align' => 'right'],
    ];
@endphp

<x-data-table
    :paginator="$notes"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('purchases.debit-notes.index')"
    empty-title="No debit notes found"
    empty-message="No debit notes match the current date range or filters."
>
    @foreach ($notes as $note)
        @php
            $partyName = $note->vendor?->name ?? 'Unknown';
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($partyName, 0, 1));
        @endphp
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($notes->firstItem() ?? 1) + $loop->index }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $note->note_date?->format('d-m-y') }}</td>
            <td class="whitespace-nowrap px-4 py-3"><x-status-badge :status="$note->status" /></td>
            <td class="whitespace-nowrap px-4 py-3">
                <a href="{{ route('purchases.debit-notes.show', $note) }}" class="font-medium text-teal-700 hover:text-teal-800">
                    {{ $note->note_number }}
                </a>
            </td>
            <td class="whitespace-nowrap px-4 py-3">
                @if ($note->purchaseInvoice)
                    <a href="{{ route('purchases.invoices.show', $note->purchaseInvoice) }}" class="font-medium text-teal-700 hover:text-teal-800">
                        {{ $note->purchaseInvoice->invoice_number }}
                    </a>
                @else
                    —
                @endif
            </td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <span class="max-w-40 truncate">{{ $partyName }}</span>
                </div>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$note->total_paise" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'debit-note-actions-'.$note->id" :label="'Actions for '.$note->note_number">
                    <x-action-menu.item :href="route('purchases.debit-notes.show', $note)" icon="view">View</x-action-menu.item>
                    <x-action-menu.item :href="route('purchases.debit-notes.print', $note)" icon="print">Print</x-action-menu.item>
                    <x-action-menu.item :href="route('purchases.debit-notes.pdf', $note)" icon="pdf">Download PDF</x-action-menu.item>
                    @if ($note->status !== \App\Enums\DocumentStatus::Cancelled)
                        @can('cancel', $note)
                            <x-action-menu.divider />
                            <x-action-menu.item
                                icon="cancel"
                                :danger="true"
                                data-modal-open="cancel-invoice"
                                data-cancel-url="{{ route('purchases.debit-notes.cancel', $note) }}"
                                data-cancel-name="{{ $note->note_number }}"
                            >Cancel</x-action-menu.item>
                        @endcan
                    @endif
                </x-action-menu>
            </td>
        </tr>
    @endforeach

    <x-slot:summary>
        <tr>
            <td colspan="6" class="px-4 py-3 text-right text-slate-500">Subtotal</td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$totals['subtotal_paise']" /></td>
            <td></td>
        </tr>
        <tr>
            <td colspan="6" class="px-4 py-3 text-right">Grand total</td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$totals['total_paise']" /></td>
            <td></td>
        </tr>
    </x-slot:summary>
</x-data-table>
