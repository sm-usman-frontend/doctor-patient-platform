<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Mail\DoctorApprovedMail;
use App\Mail\DoctorRejectedMail;
use App\Mail\DoctorRequestInfoMail;
use App\Models\AdminAuditLog;
use App\Models\AdminNotification;
use App\Models\Doctor;
use App\Models\DoctorMessage;
use App\Models\RegistrationPayment;
use App\Models\Review;
use App\Models\SearchLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Services\SubscriptionService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    use ApiResponses;

    public function me(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()->load('doctor')), 'Authenticated admin.');
    }

    public function stats(): JsonResponse
    {
        $now = now();
        return $this->success([
            'total_doctors' => Doctor::count(),
            'pending_doctors' => Doctor::where('status', 'pending')->count(),
            'approved_doctors' => Doctor::where('status', 'approved')->count(),
            'rejected_doctors' => Doctor::where('status', 'rejected')->count(),
            'suspended_doctors' => Doctor::where('status', 'suspended')->count(),
            'total_patients' => User::where('role', 'user')->count(),
            'reviews_today' => Review::whereDate('created_at', $now->toDateString())->count(),
            'pending_payments' => RegistrationPayment::where('status', 'pending')->count(),
            'expiring_soon_doctors' => Doctor::where('status', 'approved')
                ->whereBetween('subscription_ends_at', [$now, $now->copy()->addDays(3)])->count(),
            'grace_period_doctors' => Doctor::where('status', 'approved')
                ->where(function ($q) use ($now) {
                    $q->where('subscription_status', 'grace_period')
                        ->orWhere(fn ($q2) => $q2->where('subscription_ends_at', '<', $now)
                            ->where('grace_ends_at', '>=', $now));
                })->count(),
            'unread_notifications' => AdminNotification::where('is_read', false)->count(),
        ], 'Admin statistics.');
    }

    public function doctors(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected,suspended,expired'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Doctor::query()->with(['user:id,name,email,phone', 'specialization:id,name_en,name_ur', 'city:id,name_en,name_ur'])
            ->with(['registrationPayments' => fn ($q) => $q->latest()])
            ->latest();

        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['search'])) {
            $search = '%'.$data['search'].'%';
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $search)->orWhere('phone', 'like', $search))
                    ->orWhereHas('specialization', fn ($s) => $s->where('name_en', 'like', $search))
                    ->orWhereHas('city', fn ($c) => $c->where('name_en', 'like', $search));
            });
        }

        $page = $query->paginate($data['per_page'] ?? 15);
        $page->getCollection()->transform(fn (Doctor $doctor) => $this->doctorSummary($doctor));

        return $this->success($page, 'Doctors.');
    }

    public function doctor(Doctor $doctor): JsonResponse
    {
        $doctor->load(['user', 'specialization', 'city', 'province', 'availabilities', 'registrationPayments' => fn ($q) => $q->latest()]);

        return $this->success($this->doctorDetail($doctor), 'Doctor detail.');
    }

    public function paymentScreenshot(RegistrationPayment $payment): StreamedResponse|JsonResponse
    {
        if (! $payment->screenshot_path || ! Storage::disk('private')->exists($payment->screenshot_path)) {
            return $this->error('Payment screenshot not found.', 404);
        }

        return Storage::disk('private')->download(
            $payment->screenshot_path,
            'payment-screenshot-'.$payment->id.'.'.pathinfo($payment->screenshot_path, PATHINFO_EXTENSION)
        );
    }

    public function approve(Request $request, Doctor $doctor): JsonResponse
    {
        if ($doctor->status !== 'pending') {
            return $this->error('Only a pending doctor can be approved.', 422);
        }

        $payment = $doctor->registrationPayments()
            ->where('status', 'pending')->whereNotNull('screenshot_path')->latest()->first();
        if (! $payment) {
            return $this->error('Payment screenshot is required before approval. Ask the doctor to upload the payment screenshot first.', 422, [
                'payment' => ['Payment screenshot is required before approval.'],
            ]);
        }

        $days = max(1, (int) (Setting::valueFor('subscription_days', '30') ?: 30));
        $graceDays = max(0, (int) (Setting::valueFor('grace_days', '3') ?: 3));
        $start = now();
        $end = $start->copy()->addDays($days);
        $graceEnd = $end->copy()->addDays($graceDays);

        DB::transaction(function () use ($request, $doctor, $payment, $start, $end, $graceEnd) {
            $doctor->update([
                'status' => 'approved', 'rejection_reason' => null,
                'approved_at' => $start, 'approved_by' => $request->user()->id,
                'subscription_started_at' => $start, 'subscription_ends_at' => $end,
                'grace_ends_at' => $graceEnd, 'subscription_status' => 'active',
            ]);
            $payment->update([
                'status' => 'verified', 'verified_by' => $request->user()->id,
                'verified_at' => $start, 'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(), 'rejection_reason' => null,
            ]);
            AdminAuditLog::record($request->user(), 'doctor.approved', 'doctor', $doctor->id, [
                'payment_id' => $payment->id,
                'subscription_ends_at' => $end->toISOString(),
            ]);
        });

        $doctor->refresh()->load(['user', 'specialization', 'city', 'province', 'availabilities', 'registrationPayments']);
        Mail::to($doctor->user->email)->queue(new DoctorApprovedMail($doctor));

        return $this->success($this->doctorDetail($doctor), 'Doctor approved successfully.');
    }

    public function reject(Request $request, Doctor $doctor): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        if ($doctor->status !== 'pending') {
            return $this->error('Only a pending doctor can be rejected.', 422);
        }

        DB::transaction(function () use ($request, $doctor, $data) {
            $doctor->update(['status' => 'rejected', 'rejection_reason' => $data['reason']]);
            $doctor->registrationPayments()->where('status', 'pending')->update([
                'status' => 'rejected', 'rejection_reason' => $data['reason'],
                'verified_by' => $request->user()->id, 'verified_at' => now(),
            ]);
            AdminAuditLog::record($request->user(), 'doctor.rejected', 'doctor', $doctor->id, ['reason' => $data['reason']]);
        });

        $doctor->refresh()->load(['user', 'specialization', 'city', 'province', 'availabilities', 'registrationPayments']);
        Mail::to($doctor->user->email)->queue(new DoctorRejectedMail($doctor, $data['reason']));

        return $this->success($this->doctorDetail($doctor), 'Doctor rejected.');
    }

    public function requestInfo(Request $request, Doctor $doctor): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:2000'],
            'message_ur' => ['nullable', 'string', 'max:2000'],
        ]);

        $message = $doctor->messages()->create([
            'sent_by_admin_id' => $request->user()->id,
            'message_en' => $data['message'],
            'message_ur' => $data['message_ur'] ?? null,
        ]);
        AdminAuditLog::record($request->user(), 'doctor.info_requested', 'doctor', $doctor->id, ['message_id' => $message->id]);

        $doctor->load('user');
        $emailText = ($doctor->user->preferred_locale === 'ur' && ! empty($data['message_ur']))
            ? $data['message_ur'] : $data['message'];
        Mail::to($doctor->user->email)->queue(new DoctorRequestInfoMail($doctor, $emailText));

        return $this->success($message, 'Information request sent to the doctor.');
    }

    public function suspend(Request $request, Doctor $doctor): JsonResponse
    {
        if ($doctor->status !== 'approved') {
            return $this->error('Only an approved doctor can be suspended.', 422);
        }
        $doctor->update(['status' => 'suspended']);
        AdminAuditLog::record($request->user(), 'doctor.suspended', 'doctor', $doctor->id);

        return $this->success($this->doctorSummary($doctor->fresh()->load(['user', 'specialization', 'city', 'registrationPayments'])), 'Doctor suspended.');
    }

    public function activate(Request $request, Doctor $doctor): JsonResponse
    {
        if ($doctor->status !== 'suspended') {
            return $this->error('Only a suspended doctor can be activated.', 422);
        }
        $doctor->update(['status' => 'approved']);
        AdminAuditLog::record($request->user(), 'doctor.activated', 'doctor', $doctor->id);

        return $this->success($this->doctorSummary($doctor->fresh()->load(['user', 'specialization', 'city', 'registrationPayments'])), 'Doctor activated.');
    }

    public function pmdcVerified(Request $request, Doctor $doctor): JsonResponse
    {
        $data = $request->validate(['pmdc_verified' => ['required', 'boolean']]);
        $doctor->update(['pmdc_verified' => $data['pmdc_verified']]);
        AdminAuditLog::record($request->user(), 'doctor.pmdc_verified_changed', 'doctor', $doctor->id, [
            'pmdc_verified' => (bool) $data['pmdc_verified'],
        ]);

        return $this->success(['id' => $doctor->id, 'pmdc_verified' => (bool) $doctor->pmdc_verified], 'PMDC verified status updated.');
    }


    /** Pending payments, renewal payments bhi yahin aati hain. */
    public function payments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:pending,verified,rejected'],
            'type' => ['nullable', 'in:first_registration,renewal'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = RegistrationPayment::query()
            ->with(['doctor:id,name,name_ur,status,subscription_status,subscription_ends_at,grace_ends_at',
                'doctor.user:id,email,phone', 'doctor.specialization:id,name_en,name_ur', 'doctor.city:id,name_en,name_ur'])
            ->latest();
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['type'])) {
            $query->where('type', $data['type']);
        }
        $page = $query->paginate($data['per_page'] ?? 20);
        $page->getCollection()->transform(fn (RegistrationPayment $payment) => [
            'id' => $payment->id, 'type' => $payment->type, 'method' => $payment->method,
            'amount' => $payment->amount, 'status' => $payment->status,
            'has_screenshot' => (bool) $payment->screenshot_path,
            'period_start' => $payment->period_start?->toDateString(),
            'period_end' => $payment->period_end?->toDateString(),
            'rejection_reason' => $payment->rejection_reason,
            'created_at' => $payment->created_at?->toISOString(),
            'doctor' => $payment->doctor ? [
                'id' => $payment->doctor->id, 'name' => $payment->doctor->name,
                'name_ur' => $payment->doctor->name_ur, 'status' => $payment->doctor->status,
                'subscription_status' => $payment->doctor->subscription_status,
                'email' => $payment->doctor->user?->email, 'phone' => $payment->doctor->user?->phone,
                'specialization' => $payment->doctor->specialization?->name_en,
                'city' => $payment->doctor->city?->name_en,
                'subscription_ends_at' => $payment->doctor->subscription_ends_at?->toISOString(),
                'grace_ends_at' => $payment->doctor->grace_ends_at?->toISOString(),
            ] : null,
        ]);

        return $this->success($page, 'Payments.');
    }

    public function approveRenewal(Request $request, RegistrationPayment $payment, SubscriptionService $subscriptions): JsonResponse
    {
        if ($payment->type !== 'renewal' || $payment->status !== 'pending') {
            return $this->error('Only a pending renewal payment can be approved.', 422);
        }
        if (! $payment->screenshot_path) {
            return $this->error('Payment screenshot is required before renewal approval.', 422);
        }
        $doctor = $payment->doctor;
        if (! $doctor || ! in_array($doctor->status, ['approved', 'expired'], true)) {
            return $this->error('Renewal can only be approved for an approved or expired doctor.', 422);
        }

        $doctor = $subscriptions->approveRenewal($request->user(), $payment);
        $doctor->load(['user', 'specialization', 'city', 'province', 'availabilities', 'registrationPayments']);

        return $this->success($this->doctorDetail($doctor), 'Subscription renewal approved successfully.');
    }

    public function rejectRenewal(Request $request, RegistrationPayment $payment, SubscriptionService $subscriptions): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        if ($payment->type !== 'renewal' || $payment->status !== 'pending') {
            return $this->error('Only a pending renewal payment can be rejected.', 422);
        }

        $doctor = $subscriptions->rejectRenewal($request->user(), $payment, $data['reason']);
        $doctor->load(['user', 'specialization', 'city', 'province', 'availabilities', 'registrationPayments']);

        return $this->success($this->doctorDetail($doctor), 'Subscription renewal rejected.');
    }

    /**
     * Doctor ke dashboard ke top par banner message bhejo.
     * template=expiry_reminder par ready-made English/Urdu text jata hai,
     * warna admin apna message_en/message_ur likh sakta hai.
     */
    public function sendMessage(Request $request, Doctor $doctor): JsonResponse
    {
        $data = $request->validate([
            'template' => ['nullable', 'in:expiry_reminder'],
            'message' => ['nullable', 'string', 'min:3', 'max:2000', 'required_without:template'],
            'message_ur' => ['nullable', 'string', 'max:2000'],
        ]);

        if (($data['template'] ?? null) === 'expiry_reminder') {
            $end = $doctor->subscription_ends_at?->format('d M Y');
            $messageEn = 'Would you like to continue your subscription?'
                .($end ? ' It ends on '.$end.'.' : '')
                .' If the subscription is not renewed, your account will be locked and your profile will not be visible to patients.';
            $messageUr = 'کیا آپ اپنی سبسکرپشن جاری رکھنا چاہتے ہیں؟'
                .($end ? ' یہ '.$end.' کو ختم ہو جائے گی۔' : '')
                .' اگر سبسکرپشن کی تجدید نہ کی گئی تو آپ کا اکاؤنٹ بند کر دیا جائے گا اور آپ کی پروفائل مریضوں کو نظر نہیں آئے گی۔';
        } else {
            $messageEn = $data['message'];
            $messageUr = $data['message_ur'] ?? null;
        }

        $message = $doctor->messages()->create([
            'sent_by_admin_id' => $request->user()->id,
            'type' => 'admin',
            'message_en' => $messageEn,
            'message_ur' => $messageUr,
        ]);
        AdminAuditLog::record($request->user(), 'doctor.message_sent', 'doctor', $doctor->id, [
            'message_id' => $message->id, 'template' => $data['template'] ?? null,
        ]);

        return $this->success([
            'id' => $message->id, 'type' => $message->type,
            'message_en' => $message->message_en, 'message_ur' => $message->message_ur,
            'is_read' => false, 'created_at' => $message->created_at?->toISOString(),
        ], 'Message sent to the doctor dashboard.', 201);
    }

    /** Admin apna bheja banner message hata sakta hai. */
    public function deleteMessage(Request $request, Doctor $doctor, DoctorMessage $message): JsonResponse
    {
        if ($message->doctor_id !== $doctor->id) {
            abort(404);
        }
        $message->update(['is_read' => true, 'read_at' => now(), 'dismissed_at' => now()]);
        AdminAuditLog::record($request->user(), 'doctor.message_removed', 'doctor', $doctor->id, [
            'message_id' => $message->id,
        ]);

        return $this->success(null, 'Message removed from the doctor dashboard.');
    }

    public function users(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = User::query()->where('role', 'user')->latest();
        if (! empty($data['search'])) {
            $search = '%'.$data['search'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $search)
                ->orWhere('email', 'like', $search)->orWhere('phone', 'like', $search));
        }
        $page = $query->paginate($data['per_page'] ?? 15);
        $page->getCollection()->transform(fn (User $user) => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'phone' => $user->phone, 'status' => $user->status,
            'preferred_locale' => $user->preferred_locale,
            'created_at' => $user->created_at?->toISOString(),
        ]);

        return $this->success($page, 'Patients.');
    }

    public function toggleUserStatus(Request $request, User $user): JsonResponse
    {
        if ($user->role !== 'user') {
            return $this->error('Only a patient account can be changed here.', 422);
        }
        $user->update(['status' => $user->status === 'suspended' ? 'active' : 'suspended']);
        if ($user->status === 'suspended') {
            $user->tokens()->delete();
        }
        AdminAuditLog::record($request->user(), 'user.status_changed', 'user', $user->id, ['status' => $user->status]);

        return $this->success(['id' => $user->id, 'status' => $user->status], 'Patient status updated.');
    }

    public function reviews(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = Review::query()->with(['doctor:id,name', 'user:id,name,email'])->latest()
            ->paginate($data['per_page'] ?? 15);
        $page->getCollection()->transform(fn (Review $review) => $this->reviewData($review));

        return $this->success($page, 'Reviews.');
    }

    public function hideReview(Request $request, Review $review): JsonResponse
    {
        return $this->setReviewHidden($request, $review, true);
    }

    public function unhideReview(Request $request, Review $review): JsonResponse
    {
        return $this->setReviewHidden($request, $review, false);
    }

    private function setReviewHidden(Request $request, Review $review, bool $hidden): JsonResponse
    {
        $review->update(['is_hidden' => $hidden]);
        $review->doctor?->recalculateRating();
        AdminAuditLog::record($request->user(), $hidden ? 'review.hidden' : 'review.unhidden', 'review', $review->id);

        return $this->success($this->reviewData($review->fresh()->load(['doctor:id,name', 'user:id,name,email'])),
            $hidden ? 'Review hidden.' : 'Review visible again.');
    }

    public function notifications(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unread' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = AdminNotification::query()->with('doctor:id,name,status')->latest();
        if (! empty($data['unread'])) {
            $query->where('is_read', false);
        }

        return $this->success($query->paginate($data['per_page'] ?? 20), 'Admin notifications.');
    }

    public function markNotificationRead(AdminNotification $notification): JsonResponse
    {
        $notification->update(['is_read' => true, 'read_at' => now()]);

        return $this->success($notification->fresh(), 'Notification marked as read.');
    }

    public function markAllNotificationsRead(): JsonResponse
    {
        AdminNotification::where('is_read', false)->update(['is_read' => true, 'read_at' => now()]);

        return $this->success(null, 'All notifications marked as read.');
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return $this->success(
            AdminAuditLog::query()->with('admin:id,name,email')->latest()->paginate($data['per_page'] ?? 20),
            'Admin audit logs.'
        );
    }

    /**
     * Smart search ke logs. Zero-result searches khaas taur par nazar
     * aayein taake admin un lafzon ke naye alias catalog se add kar sakay.
     */
    public function searchLogs(Request $request): JsonResponse
    {
        $data = $request->validate([
            'zero_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SearchLog::query()
            ->with([
                'specialization:id,name_en,name_ur',
                'city:id,name_en,name_ur',
                'province:id,name_en,name_ur',
            ])
            ->latest();
        if (! empty($data['zero_only'])) {
            $query->where('results_count', 0);
        }

        $logs = $query->paginate($data['per_page'] ?? 20);
        $logs->getCollection()->transform(fn (SearchLog $log) => [
            'id' => $log->id,
            'query' => $log->query,
            'normalized_query' => $log->normalized_query,
            'results_count' => $log->results_count,
            'similar_results' => (bool) $log->similar_results,
            'locale' => $log->locale,
            'specialization' => $log->specialization?->name_en,
            'specialization_ur' => $log->specialization?->name_ur,
            'city' => $log->city?->name_en,
            'city_ur' => $log->city?->name_ur,
            'province' => $log->province?->name_en,
            'province_ur' => $log->province?->name_ur,
            'name_query' => $log->name_query,
            'created_at' => $log->created_at?->toISOString(),
        ]);

        $topZero = SearchLog::query()
            ->where('results_count', 0)
            ->selectRaw('query, COUNT(*) as searches')
            ->groupBy('query')
            ->orderByDesc('searches')
            ->limit(10)
            ->get()
            ->map(fn ($row) => ['query' => $row->query, 'searches' => (int) $row->searches])
            ->values();

        return $this->success([
            'logs' => $logs,
            'summary' => [
                'total' => SearchLog::count(),
                'zero_results' => SearchLog::where('results_count', 0)->count(),
                'top_zero_queries' => $topZero,
            ],
        ], 'Search logs.');
    }

    private function doctorSummary(Doctor $doctor): array
    {
        $payment = $doctor->relationLoaded('registrationPayments')
            ? $doctor->registrationPayments->first() : null;

        return [
            'id' => $doctor->id, 'name' => $doctor->name, 'name_ur' => $doctor->name_ur,
            'email' => $doctor->user?->email, 'phone' => $doctor->user?->phone,
            'specialization' => $doctor->specialization?->name_en,
            'specialization_ur' => $doctor->specialization?->name_ur,
            'city' => $doctor->city?->name_en, 'city_ur' => $doctor->city?->name_ur,
            'status' => $doctor->status, 'subscription_status' => $doctor->subscription_status,
            'subscription_started_at' => $doctor->subscription_started_at?->toISOString(),
            'subscription_ends_at' => $doctor->subscription_ends_at?->toISOString(),
            'grace_ends_at' => $doctor->grace_ends_at?->toISOString(),
            'pmdc_verified' => (bool) $doctor->pmdc_verified,
            'payment_status' => $payment?->status,
            'has_payment_screenshot' => (bool) ($payment?->screenshot_path),
            'submitted_at' => $doctor->created_at?->toISOString(),
        ];
    }

    private function doctorDetail(Doctor $doctor): array
    {
        $media = fn (?string $path) => $path ? Storage::disk('public')->url($path) : null;
        $pendingPayment = $doctor->registrationPayments
            ->first(fn ($p) => $p->status === 'pending' && $p->screenshot_path);

        return array_merge($this->doctorSummary($doctor), [
            'qualifications' => $doctor->qualifications,
            'pmdc_number' => $doctor->pmdc_number,
            'experience_years' => $doctor->experience_years,
            'clinic_name' => $doctor->clinic_name, 'address' => $doctor->address,
            'province' => $doctor->province?->name_en, 'province_ur' => $doctor->province?->name_ur,
            'fee' => $doctor->fee, 'about' => $doctor->about, 'about_ur' => $doctor->about_ur,
            'consultation_in_clinic' => (bool) $doctor->consultation_in_clinic,
            'consultation_online' => (bool) $doctor->consultation_online,
            'latitude' => $doctor->latitude !== null ? (float) $doctor->latitude : null,
            'longitude' => $doctor->longitude !== null ? (float) $doctor->longitude : null,
            'live_status' => $doctor->liveStatus(),
            'profile_image_url' => $media($doctor->profile_image),
            'clinic_image_url' => $media($doctor->clinic_image),
            'clinic_video_url' => $media($doctor->clinic_video),
            'rejection_reason' => $doctor->rejection_reason,
            'approved_at' => $doctor->approved_at?->toISOString(),
            'rating_avg' => (float) $doctor->rating_avg, 'rating_count' => $doctor->rating_count,
            'can_approve' => $doctor->status === 'pending' && (bool) $pendingPayment,
            'messages' => $doctor->messages()->whereNull('dismissed_at')->latest()->limit(20)->get()
                ->map(fn ($m) => [
                    'id' => $m->id, 'type' => $m->type,
                    'message_en' => $m->message_en, 'message_ur' => $m->message_ur,
                    'is_read' => (bool) $m->is_read,
                    'created_at' => $m->created_at?->toISOString(),
                ])->values(),
            'availabilities' => $doctor->availabilities->map(fn ($slot) => [
                'id' => $slot->id, 'day_of_week' => $slot->day_of_week,
                'start_time' => substr((string) $slot->start_time, 0, 5),
                'end_time' => substr((string) $slot->end_time, 0, 5),
                'is_active' => (bool) $slot->is_active,
            ])->values(),
            // Screenshot ka path ya URL kabhi jawab mein nahi jata, sirf
            // payment id jata hai jis se admin alag mehfooz route se dekhta hai.
            'payments' => $doctor->registrationPayments->map(fn (RegistrationPayment $payment) => [
                'id' => $payment->id, 'type' => $payment->type, 'method' => $payment->method,
                'amount' => $payment->amount, 'status' => $payment->status,
                'has_screenshot' => (bool) $payment->screenshot_path,
                'period_start' => $payment->period_start?->toDateString(),
                'period_end' => $payment->period_end?->toDateString(),
                'verified_at' => $payment->verified_at?->toISOString(),
                'rejection_reason' => $payment->rejection_reason,
                'created_at' => $payment->created_at?->toISOString(),
            ])->values(),
        ]);
    }

    private function reviewData(Review $review): array
    {
        return [
            'id' => $review->id, 'doctor_id' => $review->doctor_id,
            'doctor_name' => $review->doctor?->name,
            'patient_name' => $review->user?->name, 'patient_email' => $review->user?->email,
            'rating' => $review->rating, 'comment' => $review->comment,
            'is_hidden' => (bool) $review->is_hidden,
            'is_verified' => (bool) $review->is_verified,
            'created_at' => $review->created_at?->toISOString(),
        ];
    }
}
