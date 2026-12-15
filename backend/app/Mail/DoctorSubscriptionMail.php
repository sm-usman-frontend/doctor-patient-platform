<?php
namespace App\Mail;

/** extra = reminder | grace | locked */
class DoctorSubscriptionMail extends DoctorMail
{
    protected function mailSubject(): string
    {
        return match ([$this->extra, $this->mailLocale]) {
            ['grace', 'ur'] => 'آپ کی سبسکرپشن ختم ہو گئی ہے، مہلت باقی ہے',
            ['locked', 'ur'] => 'آپ کا اکاؤنٹ بند کر دیا گیا ہے',
            ['reminder', 'ur'] => 'آپ کی سبسکرپشن جلد ختم ہونے والی ہے',
            ['grace', 'en'] => 'Your subscription has ended, grace period remaining',
            ['locked', 'en'] => 'Your account has been locked',
            default => 'Your subscription is ending soon',
        };
    }
    protected function mailLines(): array
    {
        $end = $this->doctor->subscription_ends_at?->format('d M Y');
        $grace = $this->doctor->grace_ends_at?->format('d M Y');
        if ($this->mailLocale === 'ur') {
            return match ($this->extra) {
                'grace' => [
                    'آپ کی سبسکرپشن '.($end ?: '').' کو ختم ہو گئی ہے۔ آپ کو '.($grace ?: '').' تک مہلت دی گئی ہے۔',
                    'کیا آپ اپنی سبسکرپشن جاری رکھنا چاہتے ہیں؟ اگر تجدید نہ کی گئی تو آپ کا اکاؤنٹ بند کر دیا جائے گا اور پروفائل مریضوں کو نظر نہیں آئے گی۔',
                    'ڈیش بورڈ میں Resubscription بٹن سے ادائیگی کا اسکرین شاٹ بھیجیں۔',
                ],
                'locked' => [
                    'آپ کی سبسکرپشن اور مہلت ختم ہونے کی وجہ سے آپ کا اکاؤنٹ بند کر دیا گیا ہے اور پروفائل مریضوں کو نظر نہیں آئے گی۔',
                    'اکاؤنٹ دوبارہ چلانے کے لیے لاگ ان کر کے Resubscription سے ادائیگی کا اسکرین شاٹ بھیجیں یا ایڈمن سے رابطہ کریں۔',
                ],
                default => [
                    'آپ کی سبسکرپشن '.($end ?: '').' کو ختم ہو جائے گی۔',
                    'کیا آپ اپنی سبسکرپشن جاری رکھنا چاہتے ہیں؟ اگر تجدید نہ کی گئی تو مہلت کے بعد آپ کا اکاؤنٹ بند کر دیا جائے گا۔',
                    'ڈیش بورڈ میں Resubscription بٹن سے ادائیگی کا اسکرین شاٹ بھیجیں۔',
                ],
            };
        }

        return match ($this->extra) {
            'grace' => [
                'Your subscription ended on '.($end ?: '').'. You have a grace period until '.($grace ?: '').'.',
                'Would you like to continue your subscription? If it is not renewed, your account will be locked and your profile will not be visible to patients.',
                'Use the Resubscription button in your dashboard to send the payment screenshot.',
            ],
            'locked' => [
                'Your subscription and grace period have ended, so your account has been locked and your profile is no longer visible to patients.',
                'Log in and use Resubscription to send the payment screenshot, or contact the admin to reactivate your account.',
            ],
            default => [
                'Your subscription will end on '.($end ?: '').'.',
                'Would you like to continue your subscription? If it is not renewed, your account will be locked after the grace period.',
                'Use the Resubscription button in your dashboard to send the payment screenshot.',
            ],
        };
    }
    protected function showLogin(): bool { return true; }
}
