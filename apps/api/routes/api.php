<?php

use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\CurriculumController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('meta', MetaController::class)->name('meta');
        Route::get('curriculum/phases', [CurriculumController::class, 'phases'])->name('curriculum.phases');
        Route::get('curriculum/grades/{grade:code}/subjects', [CurriculumController::class, 'subjects'])->name('curriculum.subjects');
    });

    // Sign-up and sign-in (Sprint 1A).
    Route::prefix('auth')->name('auth.')->middleware('throttle:auth')->group(function (): void {
        Route::post('otp/request', [OtpController::class, 'store'])->name('otp.request');
        Route::post('otp/resend', [OtpController::class, 'resend'])->name('otp.resend');
        Route::post('otp/verify', [OtpController::class, 'verify'])->name('otp.verify');
        Route::post('register', [SessionController::class, 'register'])->name('register');
        Route::post('login', [SessionController::class, 'login'])->name('login');
        Route::post('password/reset', [SessionController::class, 'resetPassword'])->name('password.reset');
    });

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::get('auth/me', [SessionController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [SessionController::class, 'logout'])->name('auth.logout');
    });

    Route::middleware('throttle:webhooks')->group(function (): void {
        Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
        Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('webhooks.whatsapp');
    });
});
