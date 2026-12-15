<?php
namespace App\Mail;
class DoctorRequestInfoMail extends DoctorMail
{
    protected function mailSubject(): string
    { return $this->mailLocale === 'ur' ? 'آپ کی رجسٹریشن کے لیے مزید معلومات درکار ہیں' : 'More information is needed for your registration'; }
    protected function mailLines(): array
    {
        return $this->mailLocale === 'ur' ? [
            'آپ کی درخواست زیر جائزہ ہے۔ ایڈمن ٹیم کو درج ذیل معلومات درکار ہیں:',
            (string) $this->extra,
            'براہ کرم یہ معلومات فراہم کریں تاکہ آپ کی درخواست آگے بڑھ سکے۔',
        ] : [
            'Your application is under review. Our admin team needs the following information:',
            (string) $this->extra,
            'Please provide this information so your application can move forward.',
        ];
    }
    protected function showLogin(): bool { return true; }
}
