<?php

namespace App\Mail;

use App\Models\PaymentReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PayerReportReply extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly PaymentReport $report,
        public readonly string $reply,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'NARA support reply · '.$this->report->order?->public_reference);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payer-report-reply', with: [
            'report' => $this->report,
            'reply' => $this->reply,
        ]);
    }
}
