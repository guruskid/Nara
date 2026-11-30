<?php

namespace App\Mail;

use App\Models\Beneficiary;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BeneficiaryKycRequired extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Beneficiary $beneficiary,
        public readonly string $verificationUrl,
        public readonly ?string $reason = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Action Required — Verify Your Identity to Receive Your NARA Payment');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.beneficiary-kyc-required', with: [
            'name' => $this->beneficiary->full_name ?: $this->beneficiary->account_name,
            'url' => $this->verificationUrl,
            'reason' => $this->reason,
        ]);
    }
}
