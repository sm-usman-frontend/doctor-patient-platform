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
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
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

    public function registerDoctor(RegisterDoctorRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'role' => 'doctor',
                'preferred_locale' => $data['preferred_locale'] ?? 'en',
                'status' => 'active',
            ]);

            $doctor = Doctor::create([
                'user_id' => $user->id,
                'name' => $data['name'],
                'specialization_id' => $data['specialization_id'],
                'qualifications' => $data['qualifications'],
                'experience_years' => $data['experience_years'],
                'address' => $data['address'],
                'city_id' => $data['city_id'],
                'province_id' => $data['province_id'],
                'about' => $data['about'],
                'status' => 'pending',
                'subscription_status' => 'pending',
                'search_text' => trim($data['name'].' '.$data['qualifications']),
            ]);

            $doctor->update([
                'slug' => Str::slug($data['name']).'-'.$doctor->id,
            ]);

            return $user;
        });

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
        // Sirf ye teen fields badal sakti hain, email aur role nahi.
        $request->user()->update($request->validated());

        return $this->success(
            new UserResource($request->user()->fresh()->load('doctor')),
            'Profile updated successfully.'
        );
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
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

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        // Jawab hamesha ek jaisa hoga, chahe email mojood ho ya na ho.
        Password::sendResetLink(['email' => $request->validated('email')]);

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
                'email' => $data['email'],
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
