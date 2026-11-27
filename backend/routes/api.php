<?php

use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\TwilioWebhookController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

// Public password reset endpoints (no auth required)
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink']);
Route::post('/reset-password',  [PasswordResetController::class, 'reset']);

// Public Twilio status callback (no auth — verified by unguessable MessageSid)
Route::post('/webhooks/twilio/status', [TwilioWebhookController::class, 'status']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/member-photo', [UploadController::class, 'memberPhoto']);
});
