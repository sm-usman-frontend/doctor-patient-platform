<?php
namespace App\Mail;
use App\Models\Doctor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

abstract class DoctorMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;
    public string $mailLocale;
    public function __construct(public Doctor $doctor, public ?string $extra = null)
    {
        $this->doctor->loadMissing('user');
        $this->mailLocale = ($doctor->user?->preferred_locale === 'ur') ? 'ur' : 'en';
    }
    abstract protected function mailSubject(): string;
    /** @return string[] */
    abstract protected function mailLines(): array;
    protected function showLogin(): bool { return false; }
    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), 'Doctor-Patient Platform'),
            subject: $this->mailSubject(),
        );
    }
    public function content(): Content
    {
        $frontend = rtrim((string) config('app.frontend_url', env('FRONTEND_URL', 'http://localhost:5173')), '/');
        return new Content(view: 'emails.doctor', text: 'emails.doctor-text', with: [
            'locale' => $this->mailLocale,
            'title' => $this->mailSubject(),
            'greeting' => $this->mailLocale === 'ur'
                ? 'السلام علیکم '.$this->doctor->name.'،'
                : 'Dear '.$this->doctor->name.',',
            'lines' => $this->mailLines(),
            'loginEmail' => $this->showLogin() ? $this->doctor->user?->email : null,
            'loginUrl' => $this->showLogin() ? $frontend.'/doctor/login' : null,
        ]);
    }
}
