<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Appointment event ki professional email, patient aur doctor dono ke
 * liye. Maujooda doctor email template hi reuse hota hai
 * (emails.doctor + emails.doctor-text). Zuban recipient ki
 * preferred_locale se aati hai. Email mein password kabhi nahi jata,
 * aur doctor ki email patient ko kabhi nahi dikhti — login email
 * hamesha recipient ki apni hoti hai.
 */
class AppointmentMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $mailLocale;

    /**
     * @param  array{title_en: string, title_ur: string, body_en: string, body_ur: string, lines_en: string[], lines_ur: string[]}  $content
     */
    public function __construct(
        public Appointment $appointment,
        public User $recipient,
        public string $event,
        public array $content,
    ) {
        $this->mailLocale = $recipient->preferred_locale === 'ur' ? 'ur' : 'en';
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), 'Doctor-Patient Platform'),
            subject: $this->mailLocale === 'ur' ? $this->content['title_ur'] : $this->content['title_en'],
        );
    }

    public function content(): Content
    {
        $frontend = rtrim((string) config('app.frontend_url', env('FRONTEND_URL', 'http://localhost:5173')), '/');
        $loginPath = $this->recipient->role === 'doctor' ? '/doctor/login' : '/patient/login';

        return new Content(view: 'emails.doctor', text: 'emails.doctor-text', with: [
            'locale' => $this->mailLocale,
            'title' => $this->mailLocale === 'ur' ? $this->content['title_ur'] : $this->content['title_en'],
            'greeting' => $this->mailLocale === 'ur'
                ? 'السلام علیکم '.$this->recipient->name.'،'
                : 'Dear '.$this->recipient->name.',',
            'lines' => $this->mailLocale === 'ur' ? $this->content['lines_ur'] : $this->content['lines_en'],
            'loginEmail' => $this->recipient->email,
            'loginUrl' => $frontend.$loginPath,
        ]);
    }
}
