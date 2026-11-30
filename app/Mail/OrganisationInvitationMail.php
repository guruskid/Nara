<?php

namespace App\Mail;

use App\Models\Organisation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrganisationInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Organisation $organisation,
        public readonly string $token,
        public readonly string $role,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You are invited to '.$this->organisation->name.' on NARA');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.organisation-invitation', with: [
            'organisation' => $this->organisation,
            'role' => $this->role,
            'url' => route('developer.organisation.invitations.accept', ['token' => $this->token]),
        ]);
    }
}
