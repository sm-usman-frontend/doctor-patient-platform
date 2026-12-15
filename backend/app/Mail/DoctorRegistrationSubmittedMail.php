<?php
namespace App\Mail;
class DoctorRegistrationSubmittedMail extends DoctorMail
{
    protected function mailSubject(): string
    { return $this->mailLocale === 'ur' ? 'آپ کی رجسٹریشن موصول ہو گئی ہے' : 'Your registration has been received'; }
    protected function mailLines(): array
    {
        return $this->mailLocale === 'ur' ? [
            'آپ کی ڈاکٹر رجسٹریشن کی درخواست موصول ہو گئی ہے۔ ہماری ایڈمن ٹیم اس کا جائزہ لے گی اور 12 گھنٹے کے اندر آپ کی حیثیت اپ ڈیٹ کر دی جائے گی۔',
            'منظوری کے بعد آپ اپنے اکاؤنٹ میں لاگ ان کر کے آغاز کر سکیں گے۔',
        ] : [
            'Thank you for submitting your registration request. Our Admin Team will review your application, and your registration status will be updated within 12 hours.',
            'Once your application is approved, simply log in to your account to get started.',
        ];
    }
    protected function showLogin(): bool { return true; }
}
