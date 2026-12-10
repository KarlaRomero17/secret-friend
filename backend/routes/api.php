<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DrawController;
use App\Http\Controllers\Api\V1\DrawExclusionController;
use App\Http\Controllers\Api\V1\DrawExecutionController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ParticipantController;
use App\Http\Controllers\Api\V1\RevealController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));

    // Registro deshabilitado: app personal de un solo usuario.
    // Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

    // Revelación pública por token (el enlace se comparte por WhatsApp).
    Route::get('/reveal/{token}', [RevealController::class, 'show'])->middleware('throttle:60,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/dashboard/summary', DashboardController::class);

        Route::apiResource('/draws', DrawController::class);

        Route::get('/draws/{draw}/participants', [ParticipantController::class, 'index']);
        Route::post('/draws/{draw}/participants', [ParticipantController::class, 'store']);
        Route::patch('/draws/{draw}/participants/{participant}', [ParticipantController::class, 'update']);
        Route::delete('/draws/{draw}/participants/{participant}', [ParticipantController::class, 'destroy']);

        Route::get('/draws/{draw}/exclusions', [DrawExclusionController::class, 'index']);
        Route::post('/draws/{draw}/exclusions', [DrawExclusionController::class, 'store']);
        Route::delete('/draws/{draw}/exclusions/{exclusion}', [DrawExclusionController::class, 'destroy']);

        Route::post('/draws/{draw}/draw', [DrawExecutionController::class, 'execute'])->middleware('throttle:10,1');
        Route::post('/draws/{draw}/redraw', [DrawExecutionController::class, 'redraw'])->middleware('throttle:10,1');

        Route::get('/draws/{draw}/notifications', [NotificationController::class, 'index']);
        Route::post('/draws/{draw}/notify', [NotificationController::class, 'notify'])->middleware('throttle:10,1');
        Route::post('/draws/{draw}/notifications/{notification}/retry', [NotificationController::class, 'retry'])->middleware('throttle:30,1');
        Route::post('/draws/{draw}/notifications/{notification}/mark-shared', [NotificationController::class, 'markShared'])->middleware('throttle:60,1');
    });
});
