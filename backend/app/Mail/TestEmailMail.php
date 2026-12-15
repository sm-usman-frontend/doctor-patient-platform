<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TestEmailMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), 'Doctor-Patient Platform'),
            subject: 'Doctor-Patient Platform: email setting test',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.test', text: 'emails.test-text');
    }
}
