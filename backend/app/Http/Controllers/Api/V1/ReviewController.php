<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Patient reviews.
 *
 * Rule: har registered/login patient kisi bhi approved public doctor ko
 * rating/review de sakta hai, appointment lazmi nahi. Ek patient account
 * (ek Gmail) ek doctor ko sirf ek dafa rating de sakta hai; dusri koshish
 * par purani rating nahi badalti aur edit/delete bhi nahi hota.
 * Accepted/completed appointment walay patient ke review par Verified
 * Patient badge lagta hai, baqi reviews baghair badge ke public hote hain.
 * Doctor aur admin review nahi de sakte, guest ko login lazmi hai.
 * Super Admin abusive review hide kar sakta hai, jis par rating
 * average/count dobara calculate hoti hai.
 */
class ReviewController extends Controller
{
    use ApiResponses;

    public function store(Request $request, string $slug): JsonResponse
    {
        if ($error = $this->patientError($request)) {
            return $error;
        }
        $doctor = $this->publicDoctor($slug);
        if (! $doctor) {
            return $this->error('Doctor not found.', 404);
        }

        $data = $this->validateReview($request);

        $existing = Review::query()
            ->where('doctor_id', $doctor->id)
            ->where('user_id', $request->user()->id)
            ->first();
        if ($existing) {
            return $this->alreadyRatedError($request);
        }

        $hasConfirmedAppointment = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->where('patient_id', $request->user()->id)
            ->whereIn('status', ['accepted', 'completed'])
            ->exists();

        try {
            $review = DB::transaction(function () use ($request, $doctor, $data, $hasConfirmedAppointment) {
                $review = Review::create([
                    'doctor_id' => $doctor->id,
                    'user_id' => $request->user()->id,
                    'rating' => $data['rating'],
                    'comment' => $data['comment'] ?? null,
                    'is_verified' => $hasConfirmedAppointment,
                ]);
                $doctor->recalculateRating();

                return $review;
            });
        } catch (QueryException $e) {
            // Ek hi waqt mein dusri request aa jaye to database ki unique
            // pabandi dusri rating rok degi, jawab wohi saaf message hoga.
            $duplicate = Review::query()
                ->where('doctor_id', $doctor->id)
                ->where('user_id', $request->user()->id)
                ->exists();
            if ($duplicate) {
                return $this->alreadyRatedError($request);
            }
            throw $e;
        }

        return $this->success(
            $this->reviewData($review->fresh()->load('user:id,name'), $doctor->fresh()),
            'Review submitted.',
            201,
        );
    }

    public function update(Request $request, string $slug, Review $review): JsonResponse
    {
        if ($error = $this->patientError($request)) {
            return $error;
        }
        $doctor = $this->publicDoctor($slug);
        if (! $doctor || $review->doctor_id !== $doctor->id) {
            return $this->error('Review not found.', 404);
        }

        return $this->reviewLockedError($request);
    }

    public function destroy(Request $request, string $slug, Review $review): JsonResponse
    {
        if ($error = $this->patientError($request)) {
            return $error;
        }
        $doctor = $this->publicDoctor($slug);
        if (! $doctor || $review->doctor_id !== $doctor->id) {
            return $this->error('Review not found.', 404);
        }

        return $this->reviewLockedError($request);
    }

    public function patientReviews(Request $request): JsonResponse
    {
        if ($error = $this->patientError($request)) {
            return $error;
        }
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        $page = Review::query()
            ->where('user_id', $request->user()->id)
            ->with(['doctor:id,name,name_ur,slug,specialization_id,city_id,rating_avg,rating_count',
                'doctor.specialization:id,name_en,name_ur', 'doctor.city:id,name_en,name_ur'])
            ->latest()
            ->paginate($data['per_page'] ?? 15);
        $page->getCollection()->transform(fn (Review $review) => array_merge(
            $this->reviewData($review),
            ['doctor' => [
                'id' => $review->doctor?->id,
                'name' => $review->doctor?->name,
                'name_ur' => $review->doctor?->name_ur,
                'slug' => $review->doctor?->slug,
                'specialization' => $review->doctor?->specialization?->name_en,
                'specialization_ur' => $review->doctor?->specialization?->name_ur,
                'city' => $review->doctor?->city?->name_en,
                'city_ur' => $review->doctor?->city?->name_ur,
            ]],
        ));

        return $this->success($page, 'Your reviews.');
    }

    public function updatePatientReview(Request $request, Review $review): JsonResponse
    {
        if ($error = $this->patientError($request)) {
            return $error;
        }

        return $this->reviewLockedError($request);
    }

    public function destroyPatientReview(Request $request, Review $review): JsonResponse
    {
        if ($error = $this->patientError($request)) {
            return $error;
        }

        return $this->reviewLockedError($request);
    }

    private function alreadyRatedError(Request $request): JsonResponse
    {
        $message = $request->user()?->preferred_locale === 'ur'
            ? 'آپ اس ڈاکٹر کو پہلے ہی ریٹنگ دے چکے ہیں۔ ایک اکاؤنٹ سے ایک ڈاکٹر کو صرف ایک بار ریٹنگ دی جا سکتی ہے۔'
            : 'You have already rated this doctor. One account can rate a doctor only once.';

        return $this->error($message, 409, ['code' => ['already_rated']]);
    }

    private function reviewLockedError(Request $request): JsonResponse
    {
        $message = $request->user()?->preferred_locale === 'ur'
            ? 'ریٹنگ ایک بار دینے کے بعد بدلی یا حذف نہیں کی جا سکتی۔'
            : 'A rating cannot be changed or deleted after it has been submitted once.';

        return $this->error($message, 403, ['code' => ['review_locked']]);
    }

    private function patientError(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->role !== 'user') {
            return $this->error('Only a logged-in patient can write a review.', 403);
        }
        if ($user->status !== 'active') {
            return $this->error('Your account is not active. Please contact the admin.', 403);
        }

        return null;
    }

    private function publicDoctor(string $slug): ?Doctor
    {
        return Doctor::query()->publiclyVisible()->where('slug', $slug)->first();
    }

    private function validateReview(Request $request): array
    {
        return $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function reviewData(Review $review, ?Doctor $doctor = null): array
    {
        return [
            'id' => $review->id,
            'doctor_id' => $review->doctor_id,
            'patient_name' => $review->user?->name,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'is_hidden' => (bool) $review->is_hidden,
            'is_verified' => (bool) $review->is_verified,
            'doctor_rating_avg' => $doctor ? (float) $doctor->rating_avg : null,
            'doctor_rating_count' => $doctor?->rating_count,
            'created_at' => $review->created_at?->toISOString(),
            'updated_at' => $review->updated_at?->toISOString(),
        ];
    }
}
