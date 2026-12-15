<?php
namespace App\Mail;
class DoctorRenewalSubmittedMail extends DoctorMail
{
    protected function mailSubject(): string
    { return $this->mailLocale === 'ur' ? 'آپ کی تجدید کی درخواست موصول ہو گئی ہے' : 'Your resubscription request has been received'; }
    protected function mailLines(): array
    {
        return $this->mailLocale === 'ur' ? [
            'آپ کی سبسکرپشن کی تجدید کے لیے ادائیگی کا اسکرین شاٹ موصول ہو گیا ہے۔',
            'ایڈمن ٹیم اس کی جانچ کرے گی۔ منظوری کے بعد آپ کی نئی تاریخیں آپ کو بھیج دی جائیں گی۔',
        ] : [
            'Your resubscription payment screenshot has been received.',
            'Our admin team will verify it. Once approved, your new subscription dates will be sent to you.',
        ];
    }
    protected function showLogin(): bool { return true; }
}
