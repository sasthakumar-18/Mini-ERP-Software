<x-card title="Unpaid invoices">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p id="receipt-invoices-status" class="text-sm text-slate-600">{{ $statusMessage }}</p>
        <div class="flex gap-2">
            <x-button type="button" variant="secondary" id="auto-allocate">Auto Allocate</x-button>
            <x-button type="button" variant="secondary" id="clear-allocations">Clear</x-button>
        </div>
    </div>

    <div class="overflow-x-auto rounded-lg border border-slate-200">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="w-10 px-3 py-2"><span class="sr-only">Select</span></th>
                    <th class="px-3 py-2">Invoice No</th>
                    <th class="px-3 py-2">Date</th>
                    <th class="px-3 py-2">Due Date</th>
                    <th class="px-3 py-2 text-right">Total</th>
                    <th class="px-3 py-2 text-right">{{ $ui['settledColumn'] }}</th>
                    <th class="px-3 py-2 text-right">Balance</th>
                    <th class="px-3 py-2 text-right">Allocate Now</th>
                </tr>
            </thead>
            <tbody id="receipt-invoice-rows" class="divide-y divide-slate-100 text-slate-700">
                <tr>
                    <td colspan="8" class="px-3 py-6 text-center text-slate-500">{{ $emptyRowsMessage }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="mt-2 hidden text-sm text-red-600" data-error-for="allocations" id="allocations-error"></p>
    @error('allocations')
        <p class="mt-2 text-sm text-red-600" data-error-for="allocations">{{ $message }}</p>
    @enderror
</x-card>
