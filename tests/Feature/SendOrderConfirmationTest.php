<?php

namespace Tests\Feature;

use App\Jobs\SendOrderConfirmation;
use App\Mail\OrderConfirmationMail;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendOrderConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_created_order_sends_confirmation_mail_with_pdf_bill(): void
    {
        Mail::fake();

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 5,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_email' => 'bill@example.com',
            'customer_name' => 'Bill Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 10000,
        ]);

        $response->assertCreated();

        $invoice = SalesInvoice::query()->first();

        Mail::assertSent(OrderConfirmationMail::class, function (OrderConfirmationMail $mail) use ($invoice): bool {
            $attachment = $mail->attachments()[0];

            return $mail->hasTo('bill@example.com')
                && $mail->invoice->is($invoice)
                && str_starts_with($mail->pdf, '%PDF')
                && $attachment->as === $invoice->invoice_number.'.pdf';
        });
    }

    public function test_job_sends_mail_for_an_existing_invoice(): void
    {
        Mail::fake();

        $customer = Customer::factory()->create([
            'email' => 'job@example.com',
            'name' => 'Job Buyer',
        ]);
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-0099',
        ]);
        SalesInvoiceItem::factory()->for($invoice)->create();

        (new SendOrderConfirmation($invoice))->handle();

        Mail::assertSent(OrderConfirmationMail::class, function (OrderConfirmationMail $mail): bool {
            return $mail->hasTo('job@example.com')
                && $mail->invoice->invoice_number === 'INV-2026-0099'
                && str_starts_with($mail->pdf, '%PDF');
        });
    }
}
