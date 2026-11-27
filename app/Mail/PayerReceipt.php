<?php

namespace App\Mail;

use App\Models\PaymentOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PayerReceipt extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly PaymentOrder $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your NARA payment receipt · '.$this->order->public_reference);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payer-receipt', with: ['order' => $this->order]);
    }
}
