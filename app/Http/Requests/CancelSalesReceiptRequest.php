<?php

namespace App\Http\Requests;

use App\Enums\ReceiptStatus;
use App\Models\SalesReceipt;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CancelSalesReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $receipt = $this->route('salesReceipt');

        return $receipt instanceof SalesReceipt
            && ($this->user()?->can('cancel', $receipt) ?? false);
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cancel_reason.required' => 'Enter a reason for cancelling this receipt.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $receipt = $this->route('salesReceipt');

                if ($receipt instanceof SalesReceipt && $receipt->status === ReceiptStatus::Cancelled) {
                    $validator->errors()->add('cancel_reason', 'This receipt is already cancelled.');
                }
            },
        ];
    }
}
