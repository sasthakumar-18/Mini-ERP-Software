<?php

namespace App\Jobs;

use App\Mail\OrderConfirmationMail;
use App\Models\SalesInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendOrderConfirmation implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 180];

    public function __construct(public SalesInvoice $invoice) {}

    public function handle(): void
    {
        $invoice = $this->invoice->fresh(['customer', 'items']);

        if ($invoice === null || $invoice->customer === null) {
            Log::warning('Order confirmation skipped because the invoice or customer is missing.', [
                'invoice_id' => $this->invoice->id,
            ]);

            return;
        }

        $pdf = Pdf::loadView('pdf.sales-invoice', [
            'invoice' => $invoice,
        ])->output();

        Mail::to($invoice->customer->email)->send(
            new OrderConfirmationMail($invoice, $pdf),
        );

        Log::info('Order confirmation sent.', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'customer_email' => $invoice->customer->email,
            'grand_total_paise' => $invoice->grand_total_paise,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Order confirmation failed.', [
            'invoice_id' => $this->invoice->id,
            'invoice_number' => $this->invoice->invoice_number,
            'exception' => $exception?->getMessage(),
        ]);
    }
}
