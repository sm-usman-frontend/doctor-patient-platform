<?php
namespace App\Mail;
class DoctorRejectedMail extends DoctorMail
{
    protected function mailSubject(): string
    { return $this->mailLocale === 'ur' ? 'آپ کی رجسٹریشن کے بارے میں فیصلہ' : 'Decision about your registration'; }
    protected function mailLines(): array
    {
        return $this->mailLocale === 'ur' ? [
            'معذرت، اس وقت آپ کی ڈاکٹر رجسٹریشن منظور نہیں کی جا سکی۔',
            'وجہ: '.($this->extra ?: 'ایڈمن ٹیم سے رابطہ کریں۔'),
            'وجہ دور کر کے آپ دوبارہ درخواست دے سکتے ہیں۔',
        ] : [
            'We are sorry, your doctor registration could not be approved at this time.',
            'Reason: '.($this->extra ?: 'Please contact the admin team.'),
            'You may apply again after addressing the reason above.',
        ];
    }
}
