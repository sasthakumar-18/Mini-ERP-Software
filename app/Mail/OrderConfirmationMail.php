<?php

namespace App\Mail;

use App\Models\SalesInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SentMessage;
use Illuminate\Queue\SerializesModels;

class OrderConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public SalesInvoice $invoice,
        public string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->companyName()),
            subject: 'Order confirmation '.$this->invoice->invoice_number,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.orders.confirmation',
        );
    }

    /**
     * @param  MailFactory|Mailer  $mailer
     */
    public function send($mailer): ?SentMessage
    {
        return $this->usingCompanyName(fn (): ?SentMessage => parent::send($mailer));
    }

    public function render(): string
    {
        return $this->usingCompanyName(fn (): string => parent::render());
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function renderForAssertions(): array
    {
        return $this->usingCompanyName(fn (): array => parent::renderForAssertions());
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->pdf, $this->invoice->invoice_number.'.pdf')
                ->withMime('application/pdf'),
        ];
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function usingCompanyName(callable $callback): mixed
    {
        $companyName = $this->companyName();
        $previousName = config('app.name');

        config(['app.name' => $companyName]);

        try {
            return $callback();
        } finally {
            config(['app.name' => $previousName]);
        }
    }

    private function companyName(): string
    {
        $this->invoice->loadMissing('company');

        $name = trim((string) $this->invoice->company?->name);

        return $name !== '' ? $name : (string) config('app.name');
    }
}
