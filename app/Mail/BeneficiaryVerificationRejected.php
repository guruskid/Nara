<?php

namespace App\Mail;

use App\Models\Beneficiary;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BeneficiaryVerificationRejected extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Beneficiary $beneficiary) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'NARA Identity Verification Requires Attention');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.beneficiary-kyc-rejected', with: [
            'name' => $this->beneficiary->full_name ?: $this->beneficiary->account_name,
            'url' => route('contact'),
        ]);
    }
}
