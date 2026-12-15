<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\LookupController;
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
    Route::get('/specializations', [LookupController::class, 'specializations']);
    Route::get('/settings/payment-methods', [SettingsController::class, 'paymentMethods']);

    Route::prefix('auth')->group(function () {
        Route::post('/register-user', [AuthController::class, 'registerUser'])
            ->middleware('throttle:10,1');
        Route::post('/register-doctor', [AuthController::class, 'registerDoctor'])
            ->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:10,1');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:5,1');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:10,1');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/change-password', [AuthController::class, 'changePassword']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/me', [AuthController::class, 'updateMe']);
        // Phase 1 wala purana route bhi wohi jawab dega.
        Route::get('/user', [AuthController::class, 'me']);

        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('/me', [AdminController::class, 'me']);
            Route::get('/ping', [AdminController::class, 'me']);
        });
    });
});
