<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Mail\DoctorRenewalSubmittedMail;
use App\Models\AdminNotification;
use App\Models\City;
use App\Models\Doctor;
use App\Models\DoctorMessage;
use App\Models\Province;
use App\Models\RegistrationPayment;
use App\Models\Setting;
use App\Models\Specialization;
use App\Services\AvailabilityValidator;
use App\Services\CatalogResolver;
use App\Support\MediaTypes;
use App\Services\ImageSanitizer;
use App\Services\SmartSearchService;
use App\Services\SubscriptionService;
use App\Services\VideoDurationChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Doctor ka apna dashboard. Har route role:doctor hai aur doctor sirf
 * apna hi data dekh/badalsakta hai, URL mein kisi aur ki id nahi aati.
 * Locked doctor sirf dashboard (lock screen), messages aur
 * resubscription access kar sakta hai.
 */
class DoctorController extends Controller
{
    use ApiResponses;

    private function doctor(Request $request): Doctor
    {
        return $request->user()->doctor()->with(['user', 'specialization', 'city', 'province', 'availabilities'])
            ->firstOrFail();
    }

    private function ensureCanEdit(Doctor $doctor): void
    {
        if ($doctor->status !== 'approved') {
            abort(403, $doctor->isLocked()
                ? 'Your subscription has ended and your account is locked. Please renew your subscription or contact the admin.'
                : 'Your profile can be edited after your account is approved.');
        }
    }

    public function dashboard(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        $doctor = $this->doctor($request);
        $pendingRenewal = $doctor->registrationPayments()
            ->where('type', 'renewal')->where('status', 'pending')->latest()->first();
        $unread = $doctor->messages()->where('is_read', false)->whereNull('dismissed_at')
            ->latest()->get();

        return $this->success([
            'doctor' => $this->profileData($doctor),
            'profile_completeness' => $this->completeness($doctor),
            'subscription' => $this->subscriptionData($doctor, $subscriptions),
            'rating_avg' => (float) $doctor->rating_avg,
            'rating_count' => $doctor->rating_count,
            'reviews_count' => $doctor->reviews()->where('is_hidden', false)->count(),
            'unread_messages_count' => $unread->count(),
            'banner_messages' => $unread->map(fn (DoctorMessage $m) => $this->messageData($m))->values(),
            'pending_renewal' => $pendingRenewal ? $this->paymentData($pendingRenewal) : null,
            'admin_contact_phone' => Setting::valueFor('admin_contact_phone', '03205584403'),
        ], 'Doctor dashboard.');
    }

    public function profile(Request $request): JsonResponse
    {
        return $this->success($this->profileData($this->doctor($request)), 'Doctor profile.');
    }

    public function updateProfile(Request $request, CatalogResolver $catalog): JsonResponse
    {
        $doctor = $this->doctor($request);
        $this->ensureCanEdit($doctor);

        // Phone saaf karo, khali optional fields null.
        $merge = [];
        if (is_string($request->input('phone'))) {
            $merge['phone'] = preg_replace('/[\s\-()]+/', '', trim($request->input('phone')));
        }
        foreach (['name_ur', 'pmdc_number', 'clinic_name', 'fee', 'about_ur', 'city_name', 'custom_specialization', 'specialization_name', 'specialization_id', 'city_id', 'latitude', 'longitude'] as $field) {
            if ($request->input($field) === '') {
                $merge[$field] = null;
            }
        }
        foreach (['consultation_in_clinic', 'consultation_online'] as $field) {
            if ($request->has($field)) {
                $merge[$field] = filter_var($request->input($field), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                    ?? $request->input($field);
            }
        }
        if ($merge) {
            $request->merge($merge);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'name_ur' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^(\+92|0)3\d{9}$/'],
            'specialization_id' => ['nullable', 'integer', 'exists:specializations,id', 'required_without_all:custom_specialization,specialization_name'],
            'custom_specialization' => ['nullable', 'string', 'max:100', 'required_without_all:specialization_id,specialization_name'],
            'specialization_name' => ['nullable', 'string', 'max:100', 'required_without_all:specialization_id,custom_specialization'],
            'qualifications' => ['required', 'string', 'max:255'],
            'pmdc_number' => ['nullable', 'string', 'max:50'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:70'],
            'clinic_name' => ['nullable', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id', 'required_without:city_name'],
            'city_name' => ['nullable', 'string', 'max:100', 'required_without:city_id'],
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'about' => ['required', 'string', 'max:1000'],
            'about_ur' => ['nullable', 'string', 'max:1000'],
            'consultation_in_clinic' => ['nullable', 'boolean'],
            'consultation_online' => ['nullable', 'boolean'],
            // Clinic exact location (Near Me): dono sath ya dono khali,
            // sirf Pakistan ki hudood ke andar.
            'latitude' => ['nullable', 'numeric', 'required_with:longitude', 'between:23,37.5'],
            'longitude' => ['nullable', 'numeric', 'required_with:latitude', 'between:60.5,77.5'],
        ]);

        if (empty($data['consultation_in_clinic']) && empty($data['consultation_online'])) {
            throw ValidationException::withMessages([
                'consultation_in_clinic' => ['Select at least one consultation option.'],
            ]);
        }

        // Email aur role yahan kabhi change nahi hotay.
        DB::transaction(function () use ($doctor, $data, $catalog) {
            $doctor->user->update(['name' => $data['name'], 'phone' => $data['phone']]);
            unset($data['phone']);
            // Likha hua naam (typeahead) id par tarjeeh rakhta hai.
            $specialization = $catalog->resolveSpecialization(
                empty($data['specialization_name']) && isset($data['specialization_id'])
                    ? (int) $data['specialization_id'] : null,
                $data['specialization_name'] ?? $data['custom_specialization'] ?? null,
            );
            $city = $catalog->resolveCity(
                isset($data['city_id']) ? (int) $data['city_id'] : null,
                $data['city_name'] ?? null,
                (int) $data['province_id'],
            );
            $data['specialization_id'] = $specialization->id;
            $data['city_id'] = $city->id;
            unset($data['custom_specialization'], $data['specialization_name'], $data['city_name']);
            $province = Province::find($data['province_id']);
            $data['search_text'] = SmartSearchService::buildDoctorSearchText(
                $data['name'], $data['name_ur'] ?? null, $data['qualifications'],
                $data['clinic_name'] ?? null, $specialization, $city, $province,
            );
            $data['slug'] = (Str::slug($data['name']) ?: 'doctor').'-'.$doctor->id;
            $doctor->update($data);
        });

        return $this->success($this->profileData($this->doctor($request)), 'Profile updated successfully.');
    }

    public function updateAvailability(Request $request): JsonResponse
    {
        $doctor = $this->doctor($request);
        $this->ensureCanEdit($doctor);

        if (is_string($request->input('availability'))) {
            $decoded = json_decode($request->input('availability'), true);
            $request->merge(['availability' => is_array($decoded) ? $decoded : $request->input('availability')]);
        }

        $data = $request->validate([
            'availability' => ['present', 'array', 'max:100'],
            'availability.*.day_of_week' => ['required', 'integer', 'min:0', 'max:6'],
            'availability.*.start_time' => ['required', 'date_format:H:i'],
            'availability.*.end_time' => ['required', 'date_format:H:i'],
            'availability.*.is_active' => ['nullable', 'boolean'],
        ]);

        $errors = AvailabilityValidator::errors($data['availability']);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($doctor, $data) {
            $doctor->availabilities()->delete();
            foreach ($data['availability'] as $slot) {
                $doctor->availabilities()->create([
                    'day_of_week' => $slot['day_of_week'],
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'is_active' => $slot['is_active'] ?? true,
                ]);
            }
        });

        return $this->success($this->profileData($this->doctor($request)), 'Availability updated successfully.');
    }

    public function updateMedia(Request $request, string $type, VideoDurationChecker $videoChecker, ImageSanitizer $images): JsonResponse
    {
        $doctor = $this->doctor($request);
        $this->ensureCanEdit($doctor);
        [$column, $folder, $rules] = $this->mediaConfig($type);

        $request->validate(['file' => $rules]);

        $file = $request->file('file');
        if ($type === 'clinic_video') {
            $duration = $videoChecker->durationSeconds($file);
            $max = (float) config('media.clinic_video_max_seconds', 15);
            // Duration sirf tab check karo jab ffprobe parh sakay.
            if ($duration !== null && $duration > $max + 0.1) {
                throw ValidationException::withMessages([
                    'file' => ['The clinic video must not be longer than 15 seconds.'],
                ]);
            }
        }

        $oldPath = $doctor->{$column};
        // Tasveer EXIF/GPS ke baghair dobara encode ho kar save hoti hai.
        if ($type === 'clinic_video') {
            $extension = MediaTypes::videoExtension($file->getMimeType(), $file->getClientOriginalExtension());
            $newPath = $folder.'/'.Str::random(48).'.'.$extension;
            $saved = Storage::disk('public')->putFileAs($folder, $file, basename($newPath));
            if ($saved === false || ! Storage::disk('public')->exists($newPath)
                || Storage::disk('public')->size($newPath) === 0) {
                Storage::disk('public')->delete($newPath);
                throw ValidationException::withMessages([
                    'file' => ['Video could not be saved. Please try again.'],
                ]);
            }
        } else {
            $newPath = $images->store($file, 'public', $folder);
        }
        $doctor->update([$column => $newPath]);
        if ($oldPath && $oldPath !== $newPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return $this->success($this->profileData($this->doctor($request)), 'Media updated successfully.');
    }

    public function deleteMedia(Request $request, string $type): JsonResponse
    {
        $doctor = $this->doctor($request);
        $this->ensureCanEdit($doctor);
        [$column] = $this->mediaConfig($type);

        if ($doctor->{$column}) {
            Storage::disk('public')->delete($doctor->{$column});
            $doctor->update([$column => null]);
        }

        return $this->success($this->profileData($this->doctor($request)), 'Media removed successfully.');
    }

    /**
     * Aaj (Asia/Karachi) ki live availability set karo.
     * Sirf approved doctor; kal ki setting aaj khud null ho jati hai
     * (Doctor::liveStatus date check karta hai).
     */
    public function liveAvailability(Request $request): JsonResponse
    {
        $doctor = $this->doctor($request);
        $this->ensureCanEdit($doctor);

        $data = $request->validate([
            'available' => ['required', 'boolean'],
        ]);

        $doctor->update([
            'live_available' => $data['available'],
            'live_available_date' => now('Asia/Karachi')->toDateString(),
        ]);
        $doctor->refresh();

        return $this->success([
            'live_status' => $doctor->liveStatus(),
            'live_available_date' => $doctor->live_available_date?->toDateString(),
        ], $data['available']
            ? 'You are marked available today.'
            : 'You are marked unavailable today.');
    }

    public function reviews(Request $request): JsonResponse
    {
        $doctor = $this->doctor($request);
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        // Chupaya gaya review doctor ko bhi nazar nahi aata.
        $page = $doctor->reviews()->where('is_hidden', false)
            ->with('user:id,name')->latest()->paginate($data['per_page'] ?? 15);
        $page->getCollection()->transform(fn ($review) => [
            'id' => $review->id,
            'patient_name' => $review->user?->name,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'is_verified' => (bool) $review->is_verified,
            'created_at' => $review->created_at?->toISOString(),
        ]);

        return $this->success($page, 'Your reviews.');
    }

    public function messages(Request $request): JsonResponse
    {
        $doctor = $this->doctor($request);
        $messages = $doctor->messages()->whereNull('dismissed_at')->latest()->get();

        return $this->success(
            $messages->map(fn (DoctorMessage $m) => $this->messageData($m))->values(),
            'Admin messages.'
        );
    }

    public function markMessageRead(Request $request, DoctorMessage $message): JsonResponse
    {
        $doctor = $this->doctor($request);
        if ($message->doctor_id !== $doctor->id) {
            abort(404);
        }
        $message->update(['is_read' => true, 'read_at' => now()]);

        return $this->success($this->messageData($message->fresh()), 'Message marked as read.');
    }

    public function markAllMessagesRead(Request $request): JsonResponse
    {
        $doctor = $this->doctor($request);
        $doctor->messages()->where('is_read', false)->whereNull('dismissed_at')
            ->update(['is_read' => true, 'read_at' => now()]);

        return $this->success(null, 'All messages marked as read.');
    }

    public function resubscription(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        $doctor = $this->doctor($request);
        $pending = $doctor->registrationPayments()
            ->where('type', 'renewal')->where('status', 'pending')->latest()->first();
        $values = Setting::valuesFor([
            'easypaisa_account_number', 'easypaisa_account_title',
            'jazzcash_account_number', 'jazzcash_account_title', 'admin_contact_phone',
        ]);

        return $this->success([
            'fee' => $subscriptions->fee(),
            'currency' => 'PKR',
            'period' => 'month',
            'methods' => [
                ['key' => 'easypaisa', 'name' => 'EasyPaisa',
                    'account_number' => $values['easypaisa_account_number'] ?? '',
                    'account_title' => $values['easypaisa_account_title'] ?? ''],
                ['key' => 'jazzcash', 'name' => 'JazzCash',
                    'account_number' => $values['jazzcash_account_number'] ?? '',
                    'account_title' => $values['jazzcash_account_title'] ?? ''],
            ],
            'subscription' => $this->subscriptionData($doctor, $subscriptions),
            'pending_renewal' => $pending ? $this->paymentData($pending) : null,
            'admin_contact_phone' => $values['admin_contact_phone'] ?: '03205584403',
        ], 'Resubscription details.');
    }

    public function submitResubscription(Request $request, SubscriptionService $subscriptions, ImageSanitizer $images): JsonResponse
    {
        $doctor = $this->doctor($request);

        if (! in_array($doctor->status, ['approved', 'expired'], true)) {
            return $this->error('Resubscription is available after your account is approved.', 422);
        }

        $data = $request->validate([
            'payment_method' => ['required', 'in:easypaisa,jazzcash'],
            'payment_screenshot' => [...MediaTypes::imageRules(true), 'max:5120'],
        ]);

        $pending = $doctor->registrationPayments()
            ->where('type', 'renewal')->where('status', 'pending')->exists();
        if ($pending) {
            return $this->error(
                'Your renewal payment is already under review. Please wait for the admin decision before submitting again.',
                422,
                ['payment_screenshot' => ['A renewal payment is already pending review.']]
            );
        }

        /** @var UploadedFile $screenshot */
        $screenshot = $request->file('payment_screenshot');
        $path = $images->store($screenshot, 'private', 'payment-screenshots');

        try {
            $payment = DB::transaction(function () use ($doctor, $data, $path, $subscriptions) {
                $payment = RegistrationPayment::create([
                    'doctor_id' => $doctor->id,
                    'type' => 'renewal',
                    'method' => $data['payment_method'],
                    'amount' => $subscriptions->fee(),
                    'screenshot_path' => $path,
                    'status' => 'pending',
                ]);
                // Grace/locked halat chupani nahi hai, sirf active doctor
                // pending_renewal mein jata hai.
                if (in_array($doctor->subscription_status, ['active', 'expiring_soon'], true)) {
                    $doctor->update(['subscription_status' => 'pending_renewal']);
                }
                AdminNotification::create([
                    'doctor_id' => $doctor->id,
                    'type' => 'renewal_submitted',
                    'title' => 'Renewal payment received',
                    'message' => $doctor->name.' ne resubscription ke liye '
                        .($data['payment_method'] === 'easypaisa' ? 'EasyPaisa' : 'JazzCash')
                        .' payment screenshot bheja hai. Baraye meharbani check karke approve ya reject karein.',
                ]);

                return $payment;
            });
        } catch (\Throwable $e) {
            Storage::disk('private')->delete($path);
            throw $e;
        }

        Mail::to($doctor->user->email)->queue(new DoctorRenewalSubmittedMail($doctor));

        return $this->success(
            $this->paymentData($payment),
            'Your resubscription payment has been submitted for admin review.',
            201
        );
    }

    /** @return array{0:string,1:string,2:array} */
    private function mediaConfig(string $type): array
    {
        $image = MediaTypes::imageRules(true);

        return match ($type) {
            'profile_picture' => ['profile_image', 'doctors/profile', [...$image, 'max:2048']],
            'clinic_image' => ['clinic_image', 'doctors/clinic', [...$image, 'max:5120']],
            'clinic_video' => ['clinic_video', 'doctors/clinic-video',
                [...MediaTypes::videoRules(true), 'max:10240']],
            default => abort(404, 'Unknown media type.'),
        };
    }

    private function completeness(Doctor $doctor): int
    {
        $fields = [
            $doctor->name, $doctor->name_ur, $doctor->user?->phone,
            $doctor->specialization_id, $doctor->qualifications, $doctor->pmdc_number,
            $doctor->experience_years, $doctor->clinic_name, $doctor->address,
            $doctor->city_id, $doctor->fee, $doctor->about, $doctor->about_ur,
            $doctor->profile_image, $doctor->clinic_image, $doctor->clinic_video,
            $doctor->availabilities->isNotEmpty() ? 1 : null,
        ];
        $filled = collect($fields)->filter(fn ($value) => $value !== null && $value !== '')->count();

        return (int) round($filled / count($fields) * 100);
    }

    private function subscriptionData(Doctor $doctor, SubscriptionService $subscriptions): array
    {
        $now = now();
        $remaining = $doctor->subscription_ends_at
            ? max(0, (int) ceil($now->diffInSeconds($doctor->subscription_ends_at, false) / 86400))
            : null;
        $graceRemaining = $doctor->grace_ends_at
            ? max(0, (int) ceil($now->diffInSeconds($doctor->grace_ends_at, false) / 86400))
            : null;

        return [
            'latitude' => $doctor->latitude !== null ? (float) $doctor->latitude : null,
            'longitude' => $doctor->longitude !== null ? (float) $doctor->longitude : null,
            'live_status' => $doctor->liveStatus(),
            'live_available_date' => $doctor->live_available_date?->toDateString(),
            'status' => $doctor->status,
            'subscription_status' => $doctor->subscription_status,
            'computed_status' => $subscriptions->computedStatus($doctor),
            'is_locked' => $doctor->isLocked(),
            'joining_date' => $doctor->subscription_started_at?->toISOString(),
            'ending_date' => $doctor->subscription_ends_at?->toISOString(),
            'grace_ends_at' => $doctor->grace_ends_at?->toISOString(),
            'remaining_days' => $remaining,
            'grace_remaining_days' => $graceRemaining,
            'rejection_reason' => $doctor->rejection_reason,
        ];
    }

    private function profileData(Doctor $doctor): array
    {
        $media = fn (?string $path) => $path ? Storage::disk('public')->url($path) : null;

        return [
            'id' => $doctor->id,
            'name' => $doctor->name, 'name_ur' => $doctor->name_ur,
            'email' => $doctor->user?->email, 'phone' => $doctor->user?->phone,
            'slug' => $doctor->slug,
            'specialization_id' => $doctor->specialization_id,
            'specialization' => $doctor->specialization?->name_en,
            'specialization_ur' => $doctor->specialization?->name_ur,
            'qualifications' => $doctor->qualifications,
            'pmdc_number' => $doctor->pmdc_number,
            'pmdc_verified' => (bool) $doctor->pmdc_verified,
            'experience_years' => $doctor->experience_years,
            'clinic_name' => $doctor->clinic_name, 'address' => $doctor->address,
            'city_id' => $doctor->city_id, 'province_id' => $doctor->province_id,
            'city' => $doctor->city?->name_en, 'city_ur' => $doctor->city?->name_ur,
            'province' => $doctor->province?->name_en, 'province_ur' => $doctor->province?->name_ur,
            'fee' => $doctor->fee, 'about' => $doctor->about, 'about_ur' => $doctor->about_ur,
            'consultation_in_clinic' => (bool) $doctor->consultation_in_clinic,
            'consultation_online' => (bool) $doctor->consultation_online,
            'profile_image_url' => $media($doctor->profile_image),
            'clinic_image_url' => $media($doctor->clinic_image),
            'clinic_video_url' => $media($doctor->clinic_video),
            'latitude' => $doctor->latitude !== null ? (float) $doctor->latitude : null,
            'longitude' => $doctor->longitude !== null ? (float) $doctor->longitude : null,
            'live_status' => $doctor->liveStatus(),
            'live_available_date' => $doctor->live_available_date?->toDateString(),
            'status' => $doctor->status,
            'subscription_status' => $doctor->subscription_status,
            'rejection_reason' => $doctor->rejection_reason,
            'rating_avg' => (float) $doctor->rating_avg,
            'rating_count' => $doctor->rating_count,
            'availabilities' => $doctor->availabilities->map(fn ($slot) => [
                'id' => $slot->id, 'day_of_week' => $slot->day_of_week,
                'start_time' => substr((string) $slot->start_time, 0, 5),
                'end_time' => substr((string) $slot->end_time, 0, 5),
                'is_active' => (bool) $slot->is_active,
            ])->values(),
        ];
    }

    private function messageData(DoctorMessage $message): array
    {
        return [
            'id' => $message->id, 'type' => $message->type,
            'message_en' => $message->message_en, 'message_ur' => $message->message_ur,
            'is_read' => (bool) $message->is_read,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }

    private function paymentData(RegistrationPayment $payment): array
    {
        // Screenshot path kabhi jawab mein nahi jata.
        return [
            'id' => $payment->id, 'type' => $payment->type, 'method' => $payment->method,
            'amount' => $payment->amount, 'status' => $payment->status,
            'has_screenshot' => (bool) $payment->screenshot_path,
            'period_start' => $payment->period_start?->toDateString(),
            'period_end' => $payment->period_end?->toDateString(),
            'rejection_reason' => $payment->rejection_reason,
            'created_at' => $payment->created_at?->toISOString(),
        ];
    }
}
