<x-modal name="cancel-invoice" title="Cancel invoice">
    <form id="cancel-invoice-form" method="POST" action="#" data-ajax-form class="flex flex-col gap-3">
        @csrf
        <p id="cancel-invoice-message" class="text-sm text-slate-600">Cancel this document? Posted documents stay on record and stock is reversed.</p>
        <x-input label="Reason" name="cancel_reason" maxlength="255" required />
        <div class="flex justify-end gap-2">
            <x-button type="button" variant="secondary" data-modal-close>Keep invoice</x-button>
            <x-button type="submit" variant="danger">Cancel invoice</x-button>
        </div>
    </form>
</x-modal>
