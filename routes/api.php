<?php

declare(strict_types=1);

use App\Infrastructure\Http\Controllers\BookingController;
use App\Infrastructure\Http\Controllers\RoomBookingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    // Мои брони
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::delete('/bookings/{booking_id}', [BookingController::class, 'destroy']);

    // Брони комнаты на сегодня
    Route::get('/rooms/{room}/bookings/today', [RoomBookingController::class, 'today']);
});