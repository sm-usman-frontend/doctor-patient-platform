<?php
namespace App\Mail;
class DoctorRenewalApprovedMail extends DoctorMail
{
    protected function mailSubject(): string
    { return $this->mailLocale === 'ur' ? 'آپ کی سبسکرپشن کی تجدید منظور ہو گئی ہے' : 'Your subscription renewal has been approved'; }
    protected function mailLines(): array
    {
        $start = $this->doctor->subscription_started_at?->format('d M Y');
        $end = $this->doctor->subscription_ends_at?->format('d M Y');
        return $this->mailLocale === 'ur' ? [
            'آپ کی سبسکرپشن کی تجدید منظور کر لی گئی ہے اور آپ کا اکاؤنٹ فعال ہے۔',
            'موجودہ مدت: '.($start ?: '-').' تا '.($end ?: '-').'۔',
            'آپ کی پروفائل مریضوں کو نظر آئے گی۔',
        ] : [
            'Your subscription renewal has been approved and your account is active.',
            'Current period: '.($start ?: '-').' to '.($end ?: '-').'.',
            'Your profile is visible to patients.',
        ];
    }
    protected function showLogin(): bool { return true; }
}
