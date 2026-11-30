<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/profile', [AuthController::class, 'me']);

Route::prefix('v1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password/email', [AuthController::class, 'forgotPasswordEmail']);
    Route::post('/verify-otp/email', [AuthController::class, 'verifyOtpEmail']);
    Route::post('/reset-password/email', [AuthController::class, 'resetPasswordEmail']);
    Route::post('/forgot-password/phone', [AuthController::class, 'forgotPasswordPhone']);
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
    Route::post('/reset-password/phone', [AuthController::class, 'resetPasswordPhone']);
    Route::post('/request-phone-change', [AuthController::class, 'requestPhoneChange']);
    Route::post('/confirm-phone-change', [AuthController::class, 'confirmPhoneChange']);
    Route::middleware('internal.secret')->post('/internal/register-existing', [AuthController::class, 'registerExisting']);
    Route::middleware('internal.secret')->get('/internal/users/{uuid}', [AuthController::class, 'showInternal']);
    Route::middleware('internal.secret')->post('/internal/update-profile', [AuthController::class, 'updateProfileInternal']);
    Route::middleware('internal.secret')->post('/internal/update-password', [AuthController::class, 'updatePasswordInternal']);
    Route::middleware('internal.secret')->post('/internal/update-avatar', [AuthController::class, 'updateAvatarInternal']);
    Route::middleware('internal.secret')->post('/internal/update-email', [AuthController::class, 'updateEmailInternal']);
    Route::middleware('internal.secret')->post('/internal/request-email-change', [AuthController::class, 'requestEmailChangeInternal']);
    Route::middleware('internal.secret')->post('/internal/confirm-email-change', [AuthController::class, 'confirmEmailChangeInternal']);
    Route::middleware('internal.secret')->post('/internal/request-phone-change', [AuthController::class, 'requestPhoneChangeInternal']);
    Route::middleware('internal.secret')->post('/internal/confirm-phone-change', [AuthController::class, 'confirmPhoneChangeInternal']);
    Route::middleware('internal.secret')->post('/internal/delete-account', [AuthController::class, 'deleteAccountInternal']);
    Route::middleware('internal.secret')->group(function () {
        Route::get('/internal/users/{uuid}/addresses', [AddressController::class, 'indexInternal']);
        Route::post('/internal/users/{uuid}/addresses', [AddressController::class, 'syncInternal']);
        Route::delete('/internal/users/{uuid}/addresses/{id}', [AddressController::class, 'destroyInternal'])->whereNumber('id');
    });
    Route::prefix('internal')->group(function () {
        Route::post('/logout-all', [AuthController::class, 'logoutAllInternal']);
        Route::post('/sso/create-ticket', [AuthController::class, 'createSsoTicketInternal']);
        Route::post('/sso/validate-ticket', [AuthController::class, 'validateSsoTicketInternal']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/customer/profile', [AuthController::class, 'me']);
        Route::post('/change-password', [AuthController::class, 'changePassword']); // <-- TAMBAHKAN BARIS INI
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::post('/delete-account', [AuthController::class, 'deleteAccount']);
        Route::post('/sso/create-ticket', [AuthController::class, 'createSsoTicket']);

        // Shared Addresses (Ekosistem Bersama)
        Route::get('/addresses', [AddressController::class, 'index']);
        Route::post('/addresses', [AddressController::class, 'store']);
        Route::get('/addresses/{id}', [AddressController::class, 'show'])->whereNumber('id');
        Route::put('/addresses/{id}', [AddressController::class, 'update'])->whereNumber('id');
        Route::delete('/addresses/{id}', [AddressController::class, 'destroy'])->whereNumber('id');
        Route::post('/addresses/{id}/primary', [AddressController::class, 'setPrimary'])->whereNumber('id');
    });
});