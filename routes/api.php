<?php

use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Api\Admin\ManageController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\PublicController;
use Illuminate\Support\Facades\Route;

// ---- Public (website) ----
Route::get('/info', [PublicController::class, 'info']);
Route::get('/availability', [PublicController::class, 'availability'])->middleware('throttle:60,1');
Route::post('/quote', [PublicController::class, 'quote'])->middleware('throttle:60,1');

Route::middleware('throttle:10,1')->group(function () {
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/{reference}', [BookingController::class, 'show']);
    Route::post('/bookings/{reference}/payment-proof', [BookingController::class, 'uploadProof']);
});

// ---- Admin ----
Route::prefix('admin')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);

        Route::get('/dashboard', [AdminBookingController::class, 'dashboard']);
        Route::get('/calendar', [AdminBookingController::class, 'calendar']);
        Route::get('/bookings', [AdminBookingController::class, 'index']);
        Route::post('/bookings', [AdminBookingController::class, 'store']);
        Route::get('/bookings/{booking}', [AdminBookingController::class, 'show']);
        Route::patch('/bookings/{booking}', [AdminBookingController::class, 'update']);
        Route::get('/bookings/{booking}/payment-proof', [AdminBookingController::class, 'paymentProof']);

        Route::get('/rooms', [ManageController::class, 'rooms']);
        Route::patch('/rooms/{room}', [ManageController::class, 'updateRoom']);
        Route::get('/activities', [ManageController::class, 'activities']);
        Route::post('/activities', [ManageController::class, 'storeActivity']);
        Route::patch('/activities/{activity}', [ManageController::class, 'updateActivity']);
        Route::get('/settings', [ManageController::class, 'settings']);
        Route::put('/settings', [ManageController::class, 'updateSettings']);
    });
});
