<?php

namespace App\Http\Resources;

use App\Services\ChangeDenominationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesInvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status,
            'invoice_date' => $this->invoice_date?->toDateString(),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'items' => SalesInvoiceItemResource::collection($this->whenLoaded('items')),
            'subtotal_paise' => $this->subtotal_paise,
            'tax_paise' => $this->tax_paise,
            'round_off_paise' => $this->round_off_paise,
            'grand_total_paise' => $this->grand_total_paise,
            'amount_received_paise' => $this->amount_received_paise,
            'balance_returned_paise' => $this->balance_returned_paise,
            'change_denominations' => (new ChangeDenominationService)->breakdown($this->balance_returned_paise),
            'payment_status' => $this->payment_status,
            'paid_paise' => $this->paid_paise,
            'credited_paise' => $this->credited_paise,
            'balance_paise' => $this->balance_paise,
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount_paise' => $payment->amount_paise,
                'method' => $payment->method,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'reversed_at' => $payment->reversed_at?->toIso8601String(),
            ])),
            'posted_at' => $this->posted_at?->toIso8601String(),
        ];
    }
}
