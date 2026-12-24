@php
    $columns = [
        ['key' => 'receipt_date', 'label' => 'Date', 'sortable' => true],
        ['key' => 'status', 'label' => 'Status', 'sortable' => true],
        ['key' => 'receipt_number', 'label' => 'Receipt No', 'sortable' => true],
        ['key' => $ui['partySortKey'], 'label' => $ui['partyLabel'], 'sortable' => true],
        ['key' => 'amount', 'label' => 'Amount', 'sortable' => true, 'align' => 'right'],
        ['key' => 'allocated', 'label' => 'Allocated', 'sortable' => true, 'align' => 'right'],
        ['key' => 'unallocated', 'label' => 'Advance', 'sortable' => true, 'align' => 'right'],
    ];
@endphp

<x-data-table
    :paginator="$receipts"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route($ui['indexRoute'])"
    :empty-title="$ui['emptyListTitle']"
    :empty-message="$ui['emptyListMessage']"
>
    @foreach ($receipts as $receipt)
        @php
            $partyName = $receipt->{$ui['partyRelation']}?->name ?? 'Unknown';
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($partyName, 0, 1));
        @endphp
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($receipts->firstItem() ?? 1) + $loop->index }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $receipt->receipt_date?->format('d-m-y') }}</td>
            <td class="whitespace-nowrap px-4 py-3"><x-status-badge :status="$receipt->status" /></td>
            <td class="whitespace-nowrap px-4 py-3">
                <a href="{{ route($ui['showRoute'], $receipt) }}" class="font-medium text-teal-700 hover:text-teal-800">
                    {{ $receipt->receipt_number }}
                </a>
            </td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <span class="max-w-40 truncate">{{ $partyName }}</span>
                </div>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$receipt->amount_paise" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$receipt->allocated_paise" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$receipt->unallocated_paise" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="$ui['side'].'-receipt-actions-'.$receipt->id" :label="'Actions for '.$receipt->receipt_number">
                    <x-action-menu.item :href="route($ui['showRoute'], $receipt)" icon="view">View</x-action-menu.item>
                    <x-action-menu.item :href="route($ui['printRoute'], $receipt)" icon="print">Print</x-action-menu.item>
                    <x-action-menu.item :href="route($ui['pdfRoute'], $receipt)" icon="pdf">Download PDF</x-action-menu.item>
                    @if ($receipt->status === \App\Enums\ReceiptStatus::Posted && $receipt->unallocated_paise > 0)
                        @can('allocate', $receipt)
                            <x-action-menu.item :href="route($ui['allocateRoute'], $receipt)" icon="edit">Allocate Advance</x-action-menu.item>
                        @endcan
                    @endif
                    @if ($receipt->status !== \App\Enums\ReceiptStatus::Cancelled)
                        @can('cancel', $receipt)
                            <x-action-menu.divider />
                            <x-action-menu.item
                                icon="cancel"
                                :danger="true"
                                data-modal-open="cancel-invoice"
                                data-cancel-url="{{ route($ui['cancelRoute'], $receipt) }}"
                                data-cancel-name="{{ $receipt->receipt_number }}"
                                data-cancel-message="Cancel {{ $receipt->receipt_number }}? Allocated payments will be reversed and invoice balances recalculated."
                            >Cancel</x-action-menu.item>
                        @endcan
                    @endif
                </x-action-menu>
            </td>
        </tr>
    @endforeach

    <x-slot:summary>
        <tr>
            <td colspan="5" class="px-4 py-3 text-right text-slate-500">{{ ucfirst($ui['amountTotalsLabel']) }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$totals['amount_paise']" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$totals['allocated_paise']" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$totals['unallocated_paise']" /></td>
            <td></td>
        </tr>
    </x-slot:summary>
</x-data-table>
