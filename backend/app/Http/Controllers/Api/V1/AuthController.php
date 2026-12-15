<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangePasswordRequest;
use App\Http\Requests\Api\V1\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterDoctorRequest;
use App\Http\Requests\Api\V1\RegisterUserRequest;
use App\Http\Requests\Api\V1\ResetPasswordRequest;
use App\Http\Requests\Api\V1\UpdateMeRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\DoctorRegistrationService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    use ApiResponses;

    public function registerUser(RegisterUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => 'user',
            'preferred_locale' => $data['preferred_locale'] ?? 'en',
            'status' => 'active',
        ]);

        return $this->authResponse($user, 'Patient account created successfully.', 201);
    }

    public function registerDoctor(RegisterDoctorRequest $request, DoctorRegistrationService $service): JsonResponse
    {
        $user = $service->register($request->validated(), [
            'profile_picture' => $request->file('profile_picture'),
            'clinic_image' => $request->file('clinic_image'),
            'clinic_video' => $request->file('clinic_video'),
            'payment_screenshot' => $request->file('payment_screenshot'),
        ]);

        return $this->authResponse(
            $user,
            'Doctor registration submitted. Your account is under review.',
            201
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::where('email', $data['email'])->first();

        // Ghalat email aur ghalat password par ek hi jawab, taake kisi ko
        // pata na chale ke email system mein hai ya nahi.
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return $this->error('These credentials do not match our records.', 401, [
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        // Admin ne patient suspend kiya ho to naya token bhi na mile.
        // Doctor ki suspension doctor status mein hoti hai, woh login karke
        // suspended screen dekh sakta hai, is liye yahan sirf user status hai.
        if ($user->status !== 'active') {
            return $this->error('Your account is not active. Please contact the admin.', 403);
        }

        return $this->authResponse($user, 'Logged in successfully.');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return $this->success(null, 'Logged out successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->success(
            new UserResource($request->user()->load('doctor')),
            'Authenticated user.'
        );
    }

    public function updateMe(UpdateMeRequest $request): JsonResponse
    {
        if ($this->doctorLocked($request->user())) {
            return $this->error('Your subscription has ended and your account is locked. Please renew your subscription or contact the admin.', 403);
        }
        // Sirf ye teen fields badal sakti hain, email aur role nahi.
        $request->user()->update($request->validated());

        return $this->success(
            new UserResource($request->user()->fresh()->load('doctor')),
            'Profile updated successfully.'
        );
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        if ($this->doctorLocked($request->user())) {
            return $this->error('Your subscription has ended and your account is locked. Please renew your subscription or contact the admin.', 403);
        }
        $user = $request->user();
        $data = $request->validated();

        if (! Hash::check($data['current_password'], $user->password)) {
            return $this->error('The given data was invalid.', 422, [
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => $data['password'],
            'must_change_password' => false,
        ]);

        // Mojooda token rehne do, baaki tamam devices logout kar do.
        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()
            ->when($currentTokenId, fn ($query) => $query->where('id', '!=', $currentTokenId))
            ->delete();

        return $this->success(null, 'Password changed successfully.');
    }

    /**
     * Apna account delete karna (app store ki shart).
     *
     * Password confirm lazmi hai. Super Admin is tareeqay se delete nahi
     * ho sakta. Patient ke reviews delete ho jate hain aur mutasir
     * doctors ki rating dobara calculate hoti hai. Doctor ki public
     * profile, media, timings, messages aur payment screenshots hat
     * jate hain. Payment ka sirf ghair-shakhsi record (amount, method,
     * status, period) accounting ke liye rehta hai, naam/email/phone/
     * password aur screenshot nahi rehte.
     */
    public function deleteAccount(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role === 'admin') {
            return $this->error('The Super Admin account cannot be deleted here.', 403);
        }

        $data = $request->validate([
            'current_password' => ['required', 'string'],
        ]);
        if (! Hash::check($data['current_password'], $user->password)) {
            return $this->error('The given data was invalid.', 422, [
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $publicFiles = [];
        $privateFiles = [];

        DB::transaction(function () use ($user, &$publicFiles, &$privateFiles) {
            if ($user->role === 'user') {
                $doctorIds = $user->reviews()->pluck('doctor_id')->unique();
                $user->reviews()->delete();
                foreach ($doctorIds as $doctorId) {
                    \App\Models\Doctor::find($doctorId)?->recalculateRating();
                }
            }

            $doctor = $user->doctor()->first();
            if ($doctor) {
                foreach ([$doctor->profile_image, $doctor->clinic_image, $doctor->clinic_video] as $path) {
                    if ($path) {
                        $publicFiles[] = $path;
                    }
                }
                foreach ($doctor->registrationPayments()->get() as $payment) {
                    if ($payment->screenshot_path) {
                        $privateFiles[] = $payment->screenshot_path;
                    }
                    $payment->update(['screenshot_path' => null]);
                }

                $doctor->availabilities()->delete();
                $doctor->messages()->delete();
                $doctor->reviews()->delete();
                \App\Models\AdminNotification::where('doctor_id', $doctor->id)->delete();

                $doctor->forceFill([
                    'name' => 'Deleted doctor',
                    'name_ur' => null,
                    'slug' => 'deleted-doctor-'.$doctor->id,
                    'qualifications' => '',
                    'pmdc_number' => null,
                    'pmdc_verified' => false,
                    'clinic_name' => null,
                    'address' => '',
                    'fee' => null,
                    'about' => '',
                    'about_ur' => null,
                    'profile_image' => null,
                    'clinic_image' => null,
                    'clinic_video' => null,
                    'status' => 'expired',
                    'rejection_reason' => null,
                    'subscription_status' => 'locked',
                    'rating_avg' => 0,
                    'rating_count' => 0,
                    'search_text' => null,
                ])->save();
                $doctor->delete();
            }

            $user->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted-'.$user->id.'@deleted.invalid',
                'phone' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'status' => 'suspended',
            ])->save();
            $user->delete();
        });

        foreach ($publicFiles as $path) {
            Storage::disk('public')->delete($path);
        }
        foreach ($privateFiles as $path) {
            Storage::disk('private')->delete($path);
        }

        return $this->success(null, 'Your account has been deleted.');
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        // Jawab hamesha ek jaisa hoga, chahe email mojood ho ya na ho.
        Password::sendResetLink([
            'email' => Str::lower(trim((string) $request->validated('email'))),
        ]);

        return $this->success(
            null,
            'If an account exists for that email, a password reset link has been sent.'
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();

        $status = Password::reset(
            [
                'email' => Str::lower(trim($data['email'])),
                'password' => $data['password'],
                'password_confirmation' => $data['password_confirmation'],
                'token' => $data['token'],
            ],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();

                // Purane tamam tokens khatam, dobara login lazmi hai.
                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return $this->error('The given data was invalid.', 422, [
                'email' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        return $this->success(null, 'Password reset successfully. Please log in.');
    }

    private function doctorLocked(User $user): bool
    {
        return $user->role === 'doctor' && (bool) $user->doctor?->isLocked();
    }

    private function authResponse(User $user, string $message, int $status = 200): JsonResponse
    {
        $user->load('doctor');

        return $this->success([
            'token' => $user->createToken('api')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ], $message, $status);
    }
}
