<?php

namespace App\Services;

use App\Mail\DoctorRenewalApprovedMail;
use App\Mail\DoctorRenewalRejectedMail;
use App\Mail\DoctorSubscriptionMail;
use App\Models\AdminAuditLog;
use App\Models\AdminNotification;
use App\Models\Doctor;
use App\Models\DoctorMessage;
use App\Models\RegistrationPayment;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Subscription renewal, grace period aur account lock ke tamam rules.
 * Scheduler rozana check() chalata hai, admin renewal approve/reject
 * yahin se hota hai taake dates ka rule ek hi jagah rahe.
 */
class SubscriptionService
{
    public function subscriptionDays(): int
    {
        return max(1, (int) (Setting::valueFor('subscription_days', '30') ?: 30));
    }

    public function graceDays(): int
    {
        return max(0, (int) (Setting::valueFor('grace_days', '3') ?: 3));
    }

    public function fee(): int
    {
        return max(0, (int) (Setting::valueFor('subscription_fee', '1000') ?: 1000));
    }

    /** Dates ke hisab se subscription ki asal halat. */
    public function computedStatus(Doctor $doctor, ?CarbonInterface $now = null): string
    {
        $now ??= now();
        if (! $doctor->subscription_ends_at) {
            return $doctor->subscription_status ?: 'pending';
        }
        if ($doctor->grace_ends_at && $now->gte($doctor->grace_ends_at)) {
            return 'locked';
        }
        if ($now->gte($doctor->subscription_ends_at)) {
            return 'grace_period';
        }
        if ($now->diffInDays($doctor->subscription_ends_at) <= 3) {
            return 'expiring_soon';
        }

        return 'active';
    }

    /**
     * Rozana check: 3 din pehle reminder, expiry par admin notification aur
     * grace warning, grace khatam honay par lock. Har event ki dedupe key
     * doctor + ending date se banti hai, command dobara chalane par
     * duplicate message/notification nahi banta.
     *
     * @return array{reminders:int, expired:int, locked:int}
     */
    public function check(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $result = ['reminders' => 0, 'expired' => 0, 'locked' => 0];

        $doctors = Doctor::query()
            ->with(['user', 'specialization', 'city'])
            ->whereIn('status', ['approved', 'expired'])
            ->whereNotNull('subscription_ends_at')
            ->get();

        foreach ($doctors as $doctor) {
            $ends = $doctor->subscription_ends_at;
            $graceEnds = $doctor->grace_ends_at ?: $ends->copy()->addDays($this->graceDays());
            $cycle = $ends->toDateString();

            // 1) Ending se 3 din pehle (ya us ke andar) reminder.
            if ($doctor->status === 'approved' && $now->lt($ends)
                && $now->diffInDays($ends) <= 3) {
                if ($this->doctorMessageOnce($doctor, 'system_reminder', "reminder:{$doctor->id}:{$cycle}",
                    'Your subscription will end on '.$ends->format('d M Y').'. Would you like to continue your subscription? '
                    .'If it is not renewed, your account will be locked after the grace period and your profile will not be visible to patients.',
                    'آپ کی سبسکرپشن '.$ends->format('d M Y').' کو ختم ہو جائے گی۔ کیا آپ اپنی سبسکرپشن جاری رکھنا چاہتے ہیں؟ '
                    .'اگر تجدید نہ کی گئی تو مہلت کے بعد آپ کا اکاؤنٹ بند کر دیا جائے گا اور پروفائل مریضوں کو نظر نہیں آئے گی۔')) {
                    $result['reminders']++;
                    Mail::to($doctor->user->email)->queue(new DoctorSubscriptionMail($doctor, 'reminder'));
                }
                if ($doctor->subscription_status === 'active') {
                    $doctor->update(['subscription_status' => 'expiring_soon']);
                }
            }

            // 2) Ending date guzar gayi: grace shuru, admin ko notification.
            if ($now->gte($ends)) {
                $created = $this->adminNotificationOnce($doctor, 'subscription_expired',
                    "expired:{$doctor->id}:{$cycle}",
                    'Doctor subscription completed',
                    $doctor->name.' ('.($doctor->user?->phone ?? '').', '
                    .($doctor->specialization?->name_en ?? 'Doctor').', '.($doctor->city?->name_en ?? '')
                    .') ka month complete ho gaya hai. Joining: '
                    .($doctor->subscription_started_at?->format('d M Y') ?? '-')
                    .', Ending: '.$ends->format('d M Y').'. Grace period '.$graceEnds->format('d M Y').' tak hai.');
                if ($created) {
                    $result['expired']++;
                }

                if ($now->lt($graceEnds)) {
                    if ($this->doctorMessageOnce($doctor, 'system_grace', "grace:{$doctor->id}:{$cycle}",
                        'Your subscription has ended. You have a grace period until '.$graceEnds->format('d M Y').'. '
                        .'Would you like to continue your subscription? If it is not renewed, your account will be locked '
                        .'and your profile will not be visible to patients.',
                        'آپ کی سبسکرپشن ختم ہو گئی ہے۔ آپ کو '.$graceEnds->format('d M Y').' تک مہلت دی گئی ہے۔ '
                        .'کیا آپ اپنی سبسکرپشن جاری رکھنا چاہتے ہیں؟ اگر تجدید نہ کی گئی تو آپ کا اکاؤنٹ بند کر دیا جائے گا '
                        .'اور پروفائل مریضوں کو نظر نہیں آئے گی۔')) {
                        Mail::to($doctor->user->email)->queue(new DoctorSubscriptionMail($doctor, 'grace'));
                    }
                    if ($doctor->status === 'approved'
                        && ! in_array($doctor->subscription_status, ['grace_period', 'pending_renewal'], true)) {
                        $doctor->update(['subscription_status' => 'grace_period']);
                    }
                }
            }

            // 3) Grace bhi khatam: profile chupao, dashboard lock karo.
            if ($now->gte($graceEnds)) {
                if ($doctor->status !== 'expired' || $doctor->subscription_status !== 'locked') {
                    $doctor->update(['status' => 'expired', 'subscription_status' => 'locked']);
                }
                if ($this->adminNotificationOnce($doctor, 'subscription_locked',
                    "locked:{$doctor->id}:{$cycle}",
                    'Doctor account locked',
                    $doctor->name.' ('.($doctor->user?->phone ?? '').') ki subscription aur grace period khatam '
                    .'honay par account lock kar diya gaya hai aur profile patients se chupa di gayi hai.')) {
                    $result['locked']++;
                }
                if ($this->doctorMessageOnce($doctor, 'system_locked', "locked:{$doctor->id}:{$cycle}",
                    'Your subscription has ended and your account has been locked. '
                    .'Please renew your subscription or contact the admin.',
                    'آپ کی سبسکرپشن ختم ہو گئی ہے اور آپ کا اکاؤنٹ بند کر دیا گیا ہے۔ '
                    .'اکاؤنٹ دوبارہ چلانے کے لیے سبسکرپشن کی تجدید کریں یا ایڈمن سے رابطہ کریں۔')) {
                    Mail::to($doctor->user->email)->queue(new DoctorSubscriptionMail($doctor, 'locked'));
                }
            }
        }

        return $result;
    }

    /**
     * Renewal approve:
     * - Expiry se pehle: naye din purani ending date ke baad judte hain.
     * - Grace ya lock ke baad: nayi joining approval wala din hoti hai.
     */
    public function approveRenewal(User $admin, RegistrationPayment $payment): Doctor
    {
        $doctor = $payment->doctor()->with('user')->firstOrFail();
        $now = now();
        $days = $this->subscriptionDays();
        $graceDays = $this->graceDays();

        if ($doctor->subscription_ends_at && $doctor->subscription_ends_at->gt($now)) {
            $periodStart = $doctor->subscription_ends_at->copy();
            $startedAt = $doctor->subscription_started_at ?: $now;
        } else {
            $periodStart = $now->copy();
            $startedAt = $now->copy();
        }
        $periodEnd = $periodStart->copy()->addDays($days);
        $graceEnd = $periodEnd->copy()->addDays($graceDays);

        DB::transaction(function () use ($admin, $payment, $doctor, $now, $startedAt, $periodStart, $periodEnd, $graceEnd) {
            $payment->update([
                'status' => 'verified', 'verified_by' => $admin->id, 'verified_at' => $now,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(), 'rejection_reason' => null,
            ]);
            $doctor->update([
                'status' => 'approved', 'rejection_reason' => null,
                'subscription_started_at' => $startedAt,
                'subscription_ends_at' => $periodEnd,
                'grace_ends_at' => $graceEnd,
                'subscription_status' => 'active',
            ]);
            // Purane expiry reminder/grace/lock banner ab purane ho gaye.
            $doctor->messages()
                ->whereIn('type', ['system_reminder', 'system_grace', 'system_locked'])
                ->whereNull('dismissed_at')
                ->update(['is_read' => true, 'read_at' => $now, 'dismissed_at' => $now]);
            AdminAuditLog::record($admin, 'doctor.renewal_approved', 'doctor', $doctor->id, [
                'payment_id' => $payment->id,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
            ]);
        });

        $doctor->refresh()->load('user');
        Mail::to($doctor->user->email)->queue(new DoctorRenewalApprovedMail($doctor));

        return $doctor;
    }

    public function rejectRenewal(User $admin, RegistrationPayment $payment, string $reason): Doctor
    {
        $doctor = $payment->doctor()->with('user')->firstOrFail();

        DB::transaction(function () use ($admin, $payment, $doctor, $reason) {
            $payment->update([
                'status' => 'rejected', 'rejection_reason' => $reason,
                'verified_by' => $admin->id, 'verified_at' => now(),
            ]);
            // Pending renewal wali halat khatam, asal halat dates se wapas.
            if ($doctor->subscription_status === 'pending_renewal') {
                $doctor->update(['subscription_status' => $this->computedStatus($doctor)]);
            }
            $doctor->messages()->create([
                'sent_by_admin_id' => $admin->id,
                'type' => 'renewal_rejected',
                'message_en' => 'Your renewal payment could not be approved. Reason: '.$reason
                    .' You can submit a new payment screenshot from Resubscription.',
                'message_ur' => 'آپ کی تجدید کی ادائیگی منظور نہیں ہو سکی۔ وجہ: '.$reason
                    .' آپ Resubscription سے دوبارہ ادائیگی کا اسکرین شاٹ بھیج سکتے ہیں۔',
            ]);
            AdminAuditLog::record($admin, 'doctor.renewal_rejected', 'doctor', $doctor->id, [
                'payment_id' => $payment->id, 'reason' => $reason,
            ]);
        });

        $doctor->refresh()->load('user');
        Mail::to($doctor->user->email)->queue(new DoctorRenewalRejectedMail($doctor, $reason));

        return $doctor;
    }

    private function doctorMessageOnce(Doctor $doctor, string $type, string $key, string $en, string $ur): bool
    {
        if (DoctorMessage::where('dedupe_key', $key)->exists()) {
            return false;
        }
        DoctorMessage::create([
            'doctor_id' => $doctor->id, 'sent_by_admin_id' => null,
            'type' => $type, 'dedupe_key' => $key,
            'message_en' => $en, 'message_ur' => $ur,
        ]);

        return true;
    }

    private function adminNotificationOnce(Doctor $doctor, string $type, string $key, string $title, string $message): bool
    {
        if (AdminNotification::where('dedupe_key', $key)->exists()) {
            return false;
        }
        AdminNotification::create([
            'doctor_id' => $doctor->id, 'type' => $type, 'dedupe_key' => $key,
            'title' => $title, 'message' => $message,
        ]);

        return true;
    }
}
