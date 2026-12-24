@php
    $columns = [
        ['key' => 'invoice_date', 'label' => 'Date', 'sortable' => true],
        ['key' => 'payment_status', 'label' => 'Status', 'sortable' => true],
        ['key' => 'invoice_number', 'label' => 'Inv No', 'sortable' => true],
        ['key' => 'customer_name', 'label' => 'Party name', 'sortable' => true],
        ['key' => 'grand_total', 'label' => 'Grand total', 'sortable' => true, 'align' => 'right'],
    ];
@endphp

<x-data-table
    :paginator="$invoices"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    selectable
    :clear-url="route('sales.invoices.index')"
    :export-selected-url="route('sales.invoices.export')"
    empty-title="No invoices found"
    empty-message="No sales invoices match the current date range or filters."
>
    @foreach ($invoices as $invoice)
        @php
            $partyName = $invoice->customer?->name ?? 'Unknown';
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($partyName, 0, 1));
            $isCancelled = $invoice->status === \App\Enums\DocumentStatus::Cancelled;
            $statusLabel = $isCancelled ? 'Cancelled' : ucfirst($invoice->payment_status->value);
            $statusClasses = $isCancelled
                ? 'bg-slate-100 text-slate-600 ring-slate-500/20'
                : match ($invoice->payment_status) {
                    \App\Enums\PaymentStatus::Paid => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
                    \App\Enums\PaymentStatus::Partial => 'bg-amber-50 text-amber-800 ring-amber-600/20',
                    default => 'bg-red-50 text-red-700 ring-red-600/20',
                };
        @endphp
        <tr>
            <td class="px-4 py-3">
                <input
                    type="checkbox"
                    class="h-4 w-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                    value="{{ $invoice->id }}"
                    data-row-select
                    aria-label="Select {{ $invoice->invoice_number }}"
                >
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($invoices->firstItem() ?? 1) + $loop->index }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $invoice->invoice_date?->format('d-m-y') }}</td>
            <td class="whitespace-nowrap px-4 py-3">
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $statusClasses }}">
                    {{ $statusLabel }}
                </span>
            </td>
            <td class="whitespace-nowrap px-4 py-3">
                <a href="{{ route('sales.invoices.show', $invoice) }}" class="font-medium text-teal-700 hover:text-teal-800">
                    {{ $invoice->invoice_number }}
                </a>
            </td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <span class="max-w-40 truncate">{{ $partyName }}</span>
                </div>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$invoice->grand_total_paise" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'invoice-actions-'.$invoice->id" :label="'Actions for '.$invoice->invoice_number">
                    <x-action-menu.item :href="route('sales.invoices.show', $invoice)" icon="view">View</x-action-menu.item>

                    @if ($invoice->status !== \App\Enums\DocumentStatus::Cancelled)
                        @can('update', $invoice)
                            <x-action-menu.item
                                :href="$invoice->canBeEdited() ? route('sales.invoices.edit', $invoice) : null"
                                icon="edit"
                                :disabled="! $invoice->canBeEdited()"
                                :title="$invoice->editBlockedReason()"
                            >Edit</x-action-menu.item>
                        @endcan
                    @endif
                    @if ($invoice->status === \App\Enums\DocumentStatus::Draft)
                        <x-action-menu.item :href="route('sales.invoices.print', $invoice)" icon="print">Print</x-action-menu.item>
                        @can('cancel', $invoice)
                            <x-action-menu.divider />
                            <x-action-menu.item
                                icon="delete"
                                :danger="true"
                                data-modal-open="cancel-invoice"
                                data-cancel-url="{{ route('sales.invoices.cancel', $invoice) }}"
                                data-cancel-name="{{ $invoice->invoice_number }}"
                                data-cancel-message="Delete {{ $invoice->invoice_number }}? This draft will be cancelled and kept on record."
                            >Delete</x-action-menu.item>
                        @endcan
                    @elseif ($invoice->status === \App\Enums\DocumentStatus::Posted)
                        <x-action-menu.item :href="route('sales.invoices.print', $invoice)" icon="print">Print</x-action-menu.item>
                        <x-action-menu.item :href="route('sales.invoices.pdf', $invoice)" icon="pdf">Download PDF</x-action-menu.item>
                        @can('create', \App\Models\CreditNote::class)
                            <x-action-menu.item :href="route('sales.credit-notes.create', ['sales_invoice_id' => $invoice->id])" icon="credit-note">Create Credit Note</x-action-menu.item>
                        @endcan
                        @if ($invoice->balance_paise > 0)
                            @can('create', \App\Models\SalesReceipt::class)
                                <x-action-menu.item :href="route('sales.receipts.create', ['customer_id' => $invoice->customer_id, 'invoice_id' => $invoice->id])" icon="payment">Receive Payment</x-action-menu.item>
                            @endcan
                        @endif
                        @can('cancel', $invoice)
                            <x-action-menu.divider />
                            <x-action-menu.item
                                icon="cancel"
                                :danger="true"
                                data-modal-open="cancel-invoice"
                                data-cancel-url="{{ route('sales.invoices.cancel', $invoice) }}"
                                data-cancel-name="{{ $invoice->invoice_number }}"
                            >Cancel</x-action-menu.item>
                        @endcan
                    @else
                        <x-action-menu.item :href="route('sales.invoices.print', $invoice)" icon="print">Print</x-action-menu.item>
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
