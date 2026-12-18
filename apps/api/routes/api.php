<?php

use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\CurriculumController;
use App\Http\Controllers\Api\V1\Family\AccountController;
use App\Http\Controllers\Api\V1\Family\ConsentController;
use App\Http\Controllers\Api\V1\Family\DataExportController;
use App\Http\Controllers\Api\V1\Family\LearnerController;
use App\Http\Controllers\Api\V1\Family\OwnLoginController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\PublicController;
use App\Http\Controllers\Api\V1\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('meta', MetaController::class)->name('meta');
        Route::get('curriculum/phases', [CurriculumController::class, 'phases'])->name('curriculum.phases');
        Route::get('curriculum/grades/{grade:code}/subjects', [CurriculumController::class, 'subjects'])->name('curriculum.subjects');
        Route::get('parent-invitations/{token}', [PublicController::class, 'invitation'])->name('parent-invitations.show');
        Route::get('consent-texts', [PublicController::class, 'consentTexts'])->name('consent-texts');
        Route::get('plans', [PlanController::class, 'index'])->name('plans');
    });

    // Sign-up, sign-in and public forms (Sprint 1A/1B): tighter per-IP limit.
    Route::middleware('throttle:auth')->group(function (): void {
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::post('otp/request', [OtpController::class, 'store'])->name('otp.request');
            Route::post('otp/resend', [OtpController::class, 'resend'])->name('otp.resend');
            Route::post('otp/verify', [OtpController::class, 'verify'])->name('otp.verify');
            Route::post('register', [SessionController::class, 'register'])->name('register');
            Route::post('login', [SessionController::class, 'login'])->name('login');
            Route::post('password/reset', [SessionController::class, 'resetPassword'])->name('password.reset');
        });
        Route::post('waitlist', [PublicController::class, 'waitlist'])->name('waitlist');
        Route::post('parent-invitations', [PublicController::class, 'invite'])->name('parent-invitations.store');
    });

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::get('auth/me', [SessionController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [SessionController::class, 'logout'])->name('auth.logout');

        // Parent PIN and devices.
        Route::post('me/pin', [AccountController::class, 'setPin'])->name('me.pin');
        Route::post('me/pin/verify', [AccountController::class, 'verifyPin'])->name('me.pin.verify');
        Route::get('me/devices', [AccountController::class, 'devices'])->name('me.devices');
        Route::delete('me/devices/{device}', [AccountController::class, 'revokeDevice'])->whereNumber('device')->name('me.devices.destroy');

        // Children (Sprint 1B).
        Route::get('learners', [LearnerController::class, 'index'])->name('learners.index');
        Route::post('learners', [LearnerController::class, 'store'])->name('learners.store');
        Route::get('learners/{learner}', [LearnerController::class, 'show'])->name('learners.show');
        Route::patch('learners/{learner}', [LearnerController::class, 'update'])->name('learners.update');
        Route::delete('learners/{learner}', [LearnerController::class, 'destroy'])->name('learners.destroy');
        Route::post('learners/{learner}/restore', [LearnerController::class, 'restore'])->withTrashed()->name('learners.restore');
        Route::post('learners/{learner}/session', [LearnerController::class, 'session'])->name('learners.session');

        Route::post('learners/{learner}/login', [OwnLoginController::class, 'store'])->name('learners.login.store');
        Route::post('learners/{learner}/login/confirm', [OwnLoginController::class, 'confirm'])->name('learners.login.confirm');
        Route::delete('learners/{learner}/login', [OwnLoginController::class, 'destroy'])->name('learners.login.destroy');

        Route::get('learners/{learner}/consents', [ConsentController::class, 'index'])->name('learners.consents.index');
        Route::post('learners/{learner}/consents', [ConsentController::class, 'store'])->name('learners.consents.store');
        Route::get('learners/{learner}/consents/history', [ConsentController::class, 'history'])->name('learners.consents.history');

        Route::get('learners/{learner}/data-exports', [DataExportController::class, 'index'])->name('learners.exports.index');
        Route::post('learners/{learner}/data-exports', [DataExportController::class, 'store'])->name('learners.exports.store');
        Route::get('learners/{learner}/data-exports/{export}/download', [DataExportController::class, 'download'])->name('learners.exports.download');
    });

    Route::middleware('throttle:webhooks')->group(function (): void {
        Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
        Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('webhooks.whatsapp');
    });
});
