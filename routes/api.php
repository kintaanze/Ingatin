<?php

use App\Http\Controllers\Api\V1\DeviceActivationController;
use App\Http\Controllers\Api\V1\DeviceApiController;
use App\Http\Controllers\Api\V1\DeviceReminderController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'ingatin-api',
    ]);
});

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/devices/activate', [DeviceActivationController::class, 'store'])
        ->middleware('throttle:device-activation')
        ->name('devices.activate');

    Route::prefix('device')
        ->name('device.')
        ->middleware(['throttle:device-api', 'device.auth'])
        ->group(function () {
            Route::post('/authenticate', [DeviceApiController::class, 'authenticate'])->name('authenticate');
            Route::post('/heartbeat', [DeviceApiController::class, 'heartbeat'])->name('heartbeat');
            Route::post('/credentials/rotate', [DeviceApiController::class, 'rotateCredential'])->name('credentials.rotate');
            Route::post('/credentials/revoke', [DeviceApiController::class, 'revokeCredential'])->name('credentials.revoke');
            Route::get('/reminders', [DeviceReminderController::class, 'index'])->name('reminders.index');
            Route::put('/reminders/{reminder}/accepted', [DeviceReminderController::class, 'accepted'])->name('reminders.accepted');
            Route::put('/reminders/{reminder}/playback', [DeviceReminderController::class, 'reportPlayback'])->name('reminders.playback');
            Route::post('/errors', [DeviceApiController::class, 'reportError'])->name('errors.store');
        });
});
