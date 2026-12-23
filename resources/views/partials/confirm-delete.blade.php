<x-modal name="confirm-delete" title="Confirm delete">
    <p id="confirm-delete-message" class="text-sm text-slate-600">Delete this record?</p>
    <p id="confirm-delete-error" class="mt-2 hidden text-sm text-red-600"></p>

    <x-slot:footer>
        <x-button type="button" variant="secondary" data-modal-close>Cancel</x-button>
        <x-button type="button" variant="danger" id="confirm-delete-button">Delete</x-button>
    </x-slot:footer>
</x-modal>
