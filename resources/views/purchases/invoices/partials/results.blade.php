@php
    $columns = [
        ['key' => 'invoice_date', 'label' => 'Date', 'sortable' => true],
        ['key' => 'status', 'label' => 'Status', 'sortable' => true],
        ['key' => 'invoice_number', 'label' => 'Inv No', 'sortable' => true],
        ['key' => 'vendor_bill_number', 'label' => 'Vendor bill', 'sortable' => true],
        ['key' => 'vendor_name', 'label' => 'Party name', 'sortable' => true],
        ['key' => 'grand_total', 'label' => 'Grand total', 'sortable' => true, 'align' => 'right'],
    ];
@endphp

<x-data-table
    :paginator="$invoices"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('purchases.invoices.index')"
    empty-title="No purchase invoices found"
    empty-message="No purchase invoices match the current date range or filters."
>
    @foreach ($invoices as $invoice)
        @php
            $partyName = $invoice->vendor?->name ?? 'Unknown';
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($partyName, 0, 1));
        @endphp
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($invoices->firstItem() ?? 1) + $loop->index }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $invoice->invoice_date?->format('d-m-y') }}</td>
            <td class="whitespace-nowrap px-4 py-3"><x-status-badge :status="$invoice->status" /></td>
            <td class="whitespace-nowrap px-4 py-3">
                <a href="{{ route('purchases.invoices.show', $invoice) }}" class="font-medium text-teal-700 hover:text-teal-800">
                    {{ $invoice->invoice_number }}
                </a>
            </td>
            <td class="whitespace-nowrap px-4 py-3">{{ $invoice->vendor_bill_number ?: '—' }}</td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <span class="max-w-40 truncate">{{ $partyName }}</span>
                </div>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$invoice->grand_total_paise" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'purchase-invoice-actions-'.$invoice->id" :label="'Actions for '.$invoice->invoice_number">
                    <x-action-menu.item :href="route('purchases.invoices.show', $invoice)" icon="view">View</x-action-menu.item>
                    @if ($invoice->status !== \App\Enums\DocumentStatus::Cancelled)
                        @can('update', $invoice)
                            <x-action-menu.item
                                :href="$invoice->canBeEdited() ? route('purchases.invoices.edit', $invoice) : null"
                                icon="edit"
                                :disabled="! $invoice->canBeEdited()"
                                :title="$invoice->editBlockedReason()"
                            >Edit</x-action-menu.item>
                        @endcan
                    @endif
                    <x-action-menu.item :href="route('purchases.invoices.print', $invoice)" icon="print">Print</x-action-menu.item>
                    <x-action-menu.item :href="route('purchases.invoices.pdf', $invoice)" icon="pdf">Download PDF</x-action-menu.item>
                    @if ($invoice->status === \App\Enums\DocumentStatus::Posted)
                        @can('create', \App\Models\DebitNote::class)
                            <x-action-menu.item :href="route('purchases.debit-notes.create', ['purchase_invoice_id' => $invoice->id])" icon="credit-note">Create Debit Note</x-action-menu.item>
                        @endcan
                        @if ($invoice->balance_paise > 0)
                            @can('create', \App\Models\PurchaseReceipt::class)
                                <x-action-menu.item :href="route('purchases.receipts.create', ['vendor_id' => $invoice->vendor_id, 'invoice_id' => $invoice->id])" icon="payment">Make Payment</x-action-menu.item>
                            @endcan
                        @endif
                    @endif
                    @if ($invoice->status !== \App\Enums\DocumentStatus::Cancelled)
                        @can('cancel', $invoice)
                            <x-action-menu.divider />
                            <x-action-menu.item
                                icon="cancel"
                                :danger="true"
                                data-modal-open="cancel-invoice"
                                data-cancel-url="{{ route('purchases.invoices.cancel', $invoice) }}"
                                data-cancel-name="{{ $invoice->invoice_number }}"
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
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$totals['grand_total_paise']" /></td>
            <td></td>
        </tr>
    </x-slot:summary>
</x-data-table>
