<?php

namespace App\Http\Requests;

use App\Models\CreditNote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CancelCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('creditNote');

        return $note instanceof CreditNote
            && ($this->user()?->can('cancel', $note) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cancel_reason' => ['required', 'string', 'max:255'],
        ];
    }
}
