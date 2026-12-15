<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'API is running.',
            'data' => ['status' => 'ok'],
        ]);
    })->name('api.v1.health');

    Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
        return response()->json([
            'success' => true,
            'message' => 'Authenticated user.',
            'data' => $request->user(),
        ]);
    });
});
