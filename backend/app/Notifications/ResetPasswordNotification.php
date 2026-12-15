<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function resetUrl(object $notifiable): string
    {
        $frontendUrl = rtrim((string) config('app.frontend_url'), '/');

        return $frontendUrl.'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);
        $minutes = (int) config('auth.passwords.users.expire', 60);
        $locale = (($notifiable->preferred_locale ?? 'en') === 'ur') ? 'ur' : 'en';
        $name = trim((string) ($notifiable->name ?? ''));

        $data = $locale === 'ur' ? [
            'locale' => 'ur',
            'title' => 'اپنا پاس ورڈ دوبارہ مقرر کریں',
            'greeting' => 'السلام علیکم'.($name !== '' ? ' '.$name : '').'،',
            'intro' => 'ہمیں آپ کے اکاؤنٹ کے لیے پاس ورڈ دوبارہ مقرر کرنے کی درخواست موصول ہوئی ہے۔ نیا پاس ورڈ بنانے کے لیے نیچے والا بٹن دبائیں۔ ہم آپ کا پاس ورڈ ای میل میں نہیں بھیجتے۔',
            'buttonText' => 'نیا پاس ورڈ بنائیں',
            'expiryText' => 'یہ لنک '.$minutes.' منٹ کے بعد ختم ہو جائے گا اور صرف ایک دفعہ استعمال ہو سکتا ہے۔',
            'ignoreText' => 'اگر آپ نے یہ درخواست نہیں کی تو اس ای میل کو نظر انداز کر دیں، آپ کا پاس ورڈ تبدیل نہیں ہوگا۔',
            'resetUrl' => $url,
        ] : [
            'locale' => 'en',
            'title' => 'Reset your password',
            'greeting' => 'Hello'.($name !== '' ? ' '.$name : '').',',
            'intro' => 'We received a request to reset the password for your account. Use the button below to choose a new password. We never send your password by email.',
            'buttonText' => 'Choose a new password',
            'expiryText' => 'This link will expire in '.$minutes.' minutes and can be used only once.',
            'ignoreText' => 'If you did not request a password reset, please ignore this email. Your password will not change.',
            'resetUrl' => $url,
        ];

        return (new MailMessage)
            ->from((string) config('mail.from.address'), 'Doctor-Patient Platform')
            ->subject($locale === 'ur'
                ? 'Doctor-Patient Platform: اپنا پاس ورڈ دوبارہ مقرر کریں'
                : 'Doctor-Patient Platform: reset your password')
            ->action($data['buttonText'], $url)
            ->view(['emails.reset-password', 'emails.reset-password-text'], $data);
    }
}
