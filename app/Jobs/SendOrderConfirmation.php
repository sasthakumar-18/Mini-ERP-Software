<?php

namespace App\Jobs;

use App\Mail\OrderConfirmationMail;
use App\Models\Company;
use App\Models\SalesInvoice;
use App\Services\CurrentCompany;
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

    public int $companyId;

    public ?int $userId;

    public function __construct(public SalesInvoice $invoice)
    {
        $this->companyId = (int) $invoice->company_id;
        $this->userId = app(CurrentCompany::class)->userId();
    }

    public function handle(?CurrentCompany $currentCompany = null): void
    {
        $currentCompany ??= app(CurrentCompany::class);

        $company = Company::query()->find($this->companyId);

        if ($company === null) {
            Log::warning('Order confirmation skipped because the company is missing.', [
                'invoice_id' => $this->invoice->id,
                'company_id' => $this->companyId,
            ]);

            return;
        }

        $currentCompany->set($company, $this->userId);

        $invoice = $this->invoice->fresh(['customer', 'items', 'company']);

        if ($invoice === null || $invoice->customer === null) {
            Log::warning('Order confirmation skipped because the invoice or customer is missing.', [
                'invoice_id' => $this->invoice->id,
            ]);

            return;
        }

        $pdf = Pdf::loadView('pdf.sales-invoice', [
            'invoice' => $invoice,
            'company' => $company,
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
