<?php

namespace App\Http\Requests;

use App\Models\DebitNote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CancelDebitNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('debitNote');

        return $note instanceof DebitNote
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
