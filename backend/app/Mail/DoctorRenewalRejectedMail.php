<?php
namespace App\Mail;
class DoctorRenewalRejectedMail extends DoctorMail
{
    protected function mailSubject(): string
    { return $this->mailLocale === 'ur' ? 'آپ کی تجدید کی ادائیگی منظور نہیں ہو سکی' : 'Your renewal payment could not be approved'; }
    protected function mailLines(): array
    {
        return $this->mailLocale === 'ur' ? [
            'معذرت، آپ کی سبسکرپشن کی تجدید کی ادائیگی اس وقت منظور نہیں کی جا سکی۔',
            'وجہ: '.($this->extra ?: 'ایڈمن ٹیم سے رابطہ کریں۔'),
            'آپ اپنے ڈیش بورڈ سے دوبارہ ادائیگی کا اسکرین شاٹ بھیج سکتے ہیں۔',
        ] : [
            'We are sorry, your subscription renewal payment could not be approved at this time.',
            'Reason: '.($this->extra ?: 'Please contact the admin team.'),
            'You can submit a new payment screenshot from your dashboard.',
        ];
    }
    protected function showLogin(): bool { return true; }
}
