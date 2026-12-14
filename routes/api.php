<?php

use App\Http\Controllers\Api\V1\AhspController;
use App\Http\Controllers\Api\V1\AppConfigAndTelemetryController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\FeedbackController;
use App\Http\Controllers\Api\V1\GooglePlayController;
use App\Http\Controllers\Api\V1\MaterialSuggestionController;
use App\Http\Controllers\Api\V1\PackageController;
use App\Http\Controllers\Api\V1\PricebookController;
use App\Http\Controllers\Api\V1\ProjectSyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public health, remote config, content & package catalog
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => 'Sketyuk API v1',
        'server_time' => now()->toIso8601String(),
    ]));

    Route::get('/config', [AppConfigAndTelemetryController::class, 'config']);
    Route::get('/packages', [PackageController::class, 'index']);
    Route::post('/telemetry/events', [AppConfigAndTelemetryController::class, 'ingestEvents'])->middleware('throttle:60,1');

    // Google Play real-time developer notifications (Pub/Sub push, secret in ?token=)
    Route::post('/google-play/rtdn', [GooglePlayController::class, 'notify'])->middleware('throttle:600,1');

    // Mobile Authentication (rate limited)
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:10,1');

    // Authenticated & Active Mobile Endpoints
    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::patch('/auth/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:20,1');
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::delete('/auth/account', [AuthController::class, 'deleteAccount'])->middleware('throttle:5,1');

        // Payments: Google Play Billing (purchase in-app, server verifies & activates)
        Route::post('/purchases/google-play', [GooglePlayController::class, 'redeem'])->middleware('throttle:30,1');
        Route::get('/transactions', [PackageController::class, 'myTransactions']);

        // Master Pricebook Sync
        Route::get('/pricebook', [PricebookController::class, 'index']);

        // AHSP per daerah: regions, published AHSP libraries, published HSPK price lists
        Route::get('/regions', [AhspController::class, 'regions']);
        Route::get('/ahsp', [AhspController::class, 'libraries']);
        Route::get('/price-lists', [AhspController::class, 'priceLists']);

        // Projects & Quick Calc Sync
        Route::get('/projects', [ProjectSyncController::class, 'index']);
        Route::post('/projects/sync', [ProjectSyncController::class, 'syncProjects'])->middleware('app.build');
        Route::delete('/projects/{clientUuid}', [ProjectSyncController::class, 'destroyProject']);
        Route::get('/quick-calc', [ProjectSyncController::class, 'quickCalcIndex']);
        Route::post('/quick-calc/sync', [ProjectSyncController::class, 'syncQuickCalc'])->middleware('app.build');
        Route::delete('/quick-calc/{clientUuid}', [ProjectSyncController::class, 'destroyQuickCalc']);

        // Masukan & Lapor Bug (public board: list, submit, upvote, comment)
        Route::get('/feedback', [FeedbackController::class, 'index']);
        Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/feedback/{feedback}', [FeedbackController::class, 'show'])->whereNumber('feedback');
        Route::match(['post', 'delete'], '/feedback/{feedback}/upvote', [FeedbackController::class, 'upvote'])->whereNumber('feedback')->middleware('throttle:60,1');
        Route::post('/feedback/{feedback}/comments', [FeedbackController::class, 'comment'])->whereNumber('feedback')->middleware('throttle:20,1');
        Route::post('/feedback/{feedback}/report', [FeedbackController::class, 'report'])->whereNumber('feedback')->middleware('throttle:20,1');
        Route::post('/feedback/{feedback}/comments/{comment}/report', [FeedbackController::class, 'reportComment'])->whereNumber(['feedback', 'comment'])->middleware('throttle:20,1');

        // Material Saya: suggestions for review + approved community catalogue
        Route::post('/material-suggestions', [MaterialSuggestionController::class, 'store'])->middleware('throttle:60,1440');
        Route::get('/materials/global', [MaterialSuggestionController::class, 'global']);
    });
});
