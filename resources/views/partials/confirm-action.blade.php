<x-modal name="confirm-action" title="Please confirm">
    <p id="confirm-action-message" class="text-sm text-slate-600">Continue with this action?</p>
    <p id="confirm-action-error" class="mt-2 hidden text-sm text-red-600"></p>

    <x-slot:footer>
        <x-button type="button" variant="secondary" data-modal-close>Cancel</x-button>
        <x-button type="button" id="confirm-action-button">Confirm</x-button>
    </x-slot:footer>
</x-modal>
