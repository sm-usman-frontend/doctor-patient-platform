<?php

use App\Http\Controllers\Api\V1\AdminCatalogController;
use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AdminSettingsController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DoctorController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\PublicDoctorController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'API is running.',
            'data' => ['status' => 'ok'],
        ]);
    })->name('api.v1.health');

    // Public dropdown data, doctor registration ke liye.
    Route::get('/provinces', [LookupController::class, 'provinces']);
    Route::get('/cities', [LookupController::class, 'cities']);
    Route::get('/cities/suggestions', [LookupController::class, 'cities'])
        ->middleware('throttle:suggestions');
    Route::get('/specializations', [LookupController::class, 'specializations']);
    Route::get('/settings/payment-methods', [SettingsController::class, 'paymentMethods']);
    Route::get('/settings/support', [SettingsController::class, 'support']);

    // Patient public hissa: sirf approved active/grace doctors.
    // Search smart hai: English, Urdu aur Roman Urdu ek hi box mein.
    Route::get('/home', [PublicDoctorController::class, 'home']);
    Route::get('/doctors', [PublicDoctorController::class, 'index'])
        ->middleware('throttle:search');
    Route::get('/search/suggestions', [PublicDoctorController::class, 'suggestions'])
        ->middleware('throttle:suggestions');
    Route::get('/doctors/{slug}', [PublicDoctorController::class, 'show']);

    Route::prefix('auth')->group(function () {
        Route::post('/register-user', [AuthController::class, 'registerUser'])
            ->middleware('throttle:register');
        Route::post('/register-doctor', [AuthController::class, 'registerDoctor'])
            ->middleware('throttle:register');
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:login');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:forgot-password');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:password-action');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/change-password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:password-action');
        Route::delete('/me', [AuthController::class, 'deleteAccount'])
            ->middleware('throttle:password-action');
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/me', [AuthController::class, 'updateMe']);
        // Phase 1 wala purana route bhi wohi jawab dega.
        Route::get('/user', [AuthController::class, 'me']);

        // Patient reviews: sirf role:user, doctor/admin ko 403 milega.
        Route::post('/doctors/{slug}/reviews', [ReviewController::class, 'store'])
            ->middleware('throttle:reviews');
        Route::put('/doctors/{slug}/reviews/{review}', [ReviewController::class, 'update'])
            ->middleware('throttle:reviews');
        Route::delete('/doctors/{slug}/reviews/{review}', [ReviewController::class, 'destroy'])
            ->middleware('throttle:reviews');
        Route::get('/patient/reviews', [ReviewController::class, 'patientReviews']);
        Route::put('/patient/reviews/{review}', [ReviewController::class, 'updatePatientReview'])
            ->middleware('throttle:reviews');
        Route::delete('/patient/reviews/{review}', [ReviewController::class, 'destroyPatientReview'])
            ->middleware('throttle:reviews');

        // Appointments: patient sirf role:user, doctor/admin ko 403.
        Route::post('/doctors/{slug}/appointments', [AppointmentController::class, 'store'])
            ->middleware(['role:user', 'throttle:appointments']);
        Route::prefix('patient')->middleware('role:user')->group(function () {
            Route::get('/appointments', [AppointmentController::class, 'patientIndex']);
            Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'patientCancel']);
        });

        // Dashboard notifications: har login role, sirf apni.
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read']);

        // Doctor dashboard: sirf role:doctor, doctor sirf apna data.
        Route::prefix('doctor')->middleware('role:doctor')->group(function () {
            Route::get('/dashboard', [DoctorController::class, 'dashboard']);
            Route::get('/profile', [DoctorController::class, 'profile']);
            Route::put('/profile', [DoctorController::class, 'updateProfile']);
            Route::put('/availability', [DoctorController::class, 'updateAvailability']);
            Route::post('/media/{type}', [DoctorController::class, 'updateMedia']);
            Route::delete('/media/{type}', [DoctorController::class, 'deleteMedia']);
            Route::get('/appointments', [AppointmentController::class, 'doctorIndex']);
            Route::post('/appointments/{appointment}/accept', [AppointmentController::class, 'doctorAccept']);
            Route::post('/appointments/{appointment}/reject', [AppointmentController::class, 'doctorReject']);
            Route::post('/appointments/{appointment}/complete', [AppointmentController::class, 'doctorComplete']);
            Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'doctorCancel']);
            Route::post('/live-availability', [DoctorController::class, 'liveAvailability']);
            Route::get('/reviews', [DoctorController::class, 'reviews']);
            Route::get('/messages', [DoctorController::class, 'messages']);
            Route::post('/messages/read-all', [DoctorController::class, 'markAllMessagesRead']);
            Route::post('/messages/{message}/read', [DoctorController::class, 'markMessageRead']);
            Route::get('/resubscription', [DoctorController::class, 'resubscription']);
            Route::post('/resubscription', [DoctorController::class, 'submitResubscription'])
                ->middleware('throttle:resubscription');
        });

        // Super Admin panel: tamam routes sirf role:admin ke liye.
        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('/me', [AdminController::class, 'me']);
            Route::get('/ping', [AdminController::class, 'me']);
            Route::get('/stats', [AdminController::class, 'stats']);
            Route::get('/doctors', [AdminController::class, 'doctors']);
            Route::get('/doctors/{doctor}', [AdminController::class, 'doctor']);
            Route::post('/doctors/{doctor}/approve', [AdminController::class, 'approve']);
            Route::post('/doctors/{doctor}/reject', [AdminController::class, 'reject']);
            Route::post('/doctors/{doctor}/request-info', [AdminController::class, 'requestInfo']);
            Route::post('/doctors/{doctor}/suspend', [AdminController::class, 'suspend']);
            Route::post('/doctors/{doctor}/activate', [AdminController::class, 'activate']);
            Route::post('/doctors/{doctor}/pmdc-verified', [AdminController::class, 'pmdcVerified']);
            Route::get('/payments', [AdminController::class, 'payments']);
            Route::get('/payments/{payment}/screenshot', [AdminController::class, 'paymentScreenshot']);
            Route::post('/payments/{payment}/approve-renewal', [AdminController::class, 'approveRenewal']);
            Route::post('/payments/{payment}/reject-renewal', [AdminController::class, 'rejectRenewal']);
            Route::post('/doctors/{doctor}/message', [AdminController::class, 'sendMessage']);
            Route::delete('/doctors/{doctor}/messages/{message}', [AdminController::class, 'deleteMessage']);
            Route::get('/users', [AdminController::class, 'users']);
            Route::post('/users/{user}/toggle-status', [AdminController::class, 'toggleUserStatus']);
            Route::get('/appointments', [AppointmentController::class, 'adminIndex']);
            Route::get('/reviews', [AdminController::class, 'reviews']);
            Route::post('/reviews/{review}/hide', [AdminController::class, 'hideReview']);
            Route::post('/reviews/{review}/unhide', [AdminController::class, 'unhideReview']);
            Route::get('/settings', [AdminSettingsController::class, 'index']);
            Route::put('/settings', [AdminSettingsController::class, 'update']);
            Route::get('/notifications', [AdminController::class, 'notifications']);
            Route::post('/notifications/read-all', [AdminController::class, 'markAllNotificationsRead']);
            Route::post('/notifications/{notification}/read', [AdminController::class, 'markNotificationRead']);
            Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
            Route::get('/search-logs', [AdminController::class, 'searchLogs']);
            Route::get('/specializations', [AdminCatalogController::class, 'specializations']);
            Route::post('/specializations', [AdminCatalogController::class, 'storeSpecialization']);
            Route::put('/specializations/{specialization}', [AdminCatalogController::class, 'updateSpecialization']);
            Route::delete('/specializations/{specialization}', [AdminCatalogController::class, 'destroySpecialization']);
            Route::get('/cities', [AdminCatalogController::class, 'cities']);
            Route::post('/cities', [AdminCatalogController::class, 'storeCity']);
            Route::put('/cities/{city}', [AdminCatalogController::class, 'updateCity']);
            Route::delete('/cities/{city}', [AdminCatalogController::class, 'destroyCity']);
            Route::get('/specialization-aliases', [AdminCatalogController::class, 'specializationAliases']);
            Route::post('/specialization-aliases', [AdminCatalogController::class, 'storeSpecializationAlias']);
            Route::put('/specialization-aliases/{alias}', [AdminCatalogController::class, 'updateSpecializationAlias']);
            Route::delete('/specialization-aliases/{alias}', [AdminCatalogController::class, 'destroySpecializationAlias']);
            Route::get('/city-aliases', [AdminCatalogController::class, 'cityAliases']);
            Route::post('/city-aliases', [AdminCatalogController::class, 'storeCityAlias']);
            Route::put('/city-aliases/{alias}', [AdminCatalogController::class, 'updateCityAlias']);
            Route::delete('/city-aliases/{alias}', [AdminCatalogController::class, 'destroyCityAlias']);
        });
    });
});
