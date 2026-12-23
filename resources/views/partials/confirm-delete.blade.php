<x-modal name="confirm-delete" title="Confirm delete">
    <p id="confirm-delete-message" class="text-sm text-slate-600">Delete this record?</p>

    <x-slot:footer>
        <x-button type="button" variant="secondary" data-modal-close>Cancel</x-button>
        <x-button type="button" variant="danger" id="confirm-delete-button">Delete</x-button>
    </x-slot:footer>
</x-modal>
