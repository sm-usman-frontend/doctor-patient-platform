<?php
namespace App\Mail;
class DoctorApprovedMail extends DoctorMail
{
    protected function mailSubject(): string
    { return $this->mailLocale === 'ur' ? 'مبارک ہو، آپ کا اکاؤنٹ منظور ہو گیا ہے' : 'Welcome, your account has been approved'; }
    protected function mailLines(): array
    {
        $end = $this->doctor->subscription_ends_at?->format('d M Y');
        return $this->mailLocale === 'ur' ? [
            'خوش آمدید! آپ کا ڈاکٹر اکاؤنٹ منظور کر لیا گیا ہے اور آپ کی پروفائل اب مریضوں کو نظر آئے گی۔',
            $end ? 'آپ کی سبسکرپشن '.$end.' تک فعال ہے۔' : 'آپ کی سبسکرپشن فعال ہے۔',
            'اپنے اسی ای میل اور اس پاس ورڈ سے لاگ ان کریں جو آپ نے رجسٹریشن کے وقت خود بنایا تھا۔',
        ] : [
            'Welcome! Your doctor account has been approved and your profile is now visible to patients.',
            $end ? 'Your subscription is active until '.$end.'.' : 'Your subscription is now active.',
            'Log in with this email and the password you created during registration.',
        ];
    }
    protected function showLogin(): bool { return true; }
}
