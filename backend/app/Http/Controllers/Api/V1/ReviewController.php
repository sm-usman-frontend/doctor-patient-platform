<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Patient reviews.
 *
 * Rule: ek patient ek doctor ko ek hi review de sakta hai. Dobara POST
 * karne par naya review nahi banta, purana review update ho jata hai.
 * Doctor aur admin review nahi de sakte, guest ko login lazmi hai.
 * Har change par doctor ki rating average/count dobara calculate hoti hai.
 * Admin ka chupaya gaya review patient ke edit se dobara visible nahi hota.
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

        // Verified review rule: NAYA review sirf tab jab patient ki is
        // doctor ke sath accepted ya completed appointment ho. Purana
        // review update hamesha chalta rahega, purane reviews delete
        // nahi hote.
        $existing = Review::query()
            ->where('doctor_id', $doctor->id)
            ->where('user_id', $request->user()->id)
            ->first();
        $hasConfirmedAppointment = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->where('patient_id', $request->user()->id)
            ->whereIn('status', ['accepted', 'completed'])
            ->exists();
        if (! $existing && ! $hasConfirmedAppointment) {
            return $this->error(
                'Please confirm an appointment with this doctor before writing a review.',
                403,
            );
        }

        $review = DB::transaction(function () use ($request, $doctor, $data, $existing, $hasConfirmedAppointment) {
            $review = Review::updateOrCreate(
                ['doctor_id' => $doctor->id, 'user_id' => $request->user()->id],
                [
                    'rating' => $data['rating'],
                    'comment' => $data['comment'] ?? null,
                    // Naya review verified; purana review update par
                    // verified tab banta hai jab confirmed appointment ho,
                    // warna purani halat barqarar rehti hai.
                    'is_verified' => $hasConfirmedAppointment
                        ? true
                        : (bool) ($existing?->is_verified ?? false),
                ],
            );
            $doctor->recalculateRating();

            return $review;
        });

        return $this->success(
            $this->reviewData($review->fresh()->load('user:id,name'), $doctor->fresh()),
            $review->wasRecentlyCreated ? 'Review submitted.' : 'Review updated.',
            $review->wasRecentlyCreated ? 201 : 200,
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

        return $this->updateOwnReview($request, $review, $doctor);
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

        return $this->deleteOwnReview($request, $review, $doctor);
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

        return $this->updateOwnReview($request, $review, $review->doctor);
    }

    public function destroyPatientReview(Request $request, Review $review): JsonResponse
    {
        if ($error = $this->patientError($request)) {
            return $error;
        }

        return $this->deleteOwnReview($request, $review, $review->doctor);
    }

    private function updateOwnReview(Request $request, Review $review, ?Doctor $doctor): JsonResponse
    {
        if ($review->user_id !== $request->user()->id) {
            return $this->error('You can only edit your own review.', 403);
        }
        $data = $this->validateReview($request);

        DB::transaction(function () use ($review, $doctor, $data) {
            // is_hidden yahan change nahi hota, admin ka chupaya review
            // patient ke edit se wapas visible nahi hoga.
            $review->update(['rating' => $data['rating'], 'comment' => $data['comment'] ?? null]);
            $doctor?->recalculateRating();
        });

        return $this->success(
            $this->reviewData($review->fresh()->load('user:id,name'), $doctor?->fresh()),
            'Review updated.',
        );
    }

    private function deleteOwnReview(Request $request, Review $review, ?Doctor $doctor): JsonResponse
    {
        if ($review->user_id !== $request->user()->id) {
            return $this->error('You can only delete your own review.', 403);
        }

        DB::transaction(function () use ($review, $doctor) {
            $review->delete();
            $doctor?->recalculateRating();
        });

        return $this->success([
            'deleted' => true,
            'doctor_rating_avg' => $doctor ? (float) $doctor->fresh()->rating_avg : null,
            'doctor_rating_count' => $doctor?->fresh()->rating_count,
        ], 'Review deleted.');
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
