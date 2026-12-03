<?php

use App\Http\Controllers\Api\V1\AppConfigAndTelemetryController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\PackageController;
use App\Http\Controllers\Api\V1\PricebookController;
use App\Http\Controllers\Api\V1\ProjectSyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public health, remote config, content & package catalog
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => 'Ruangin API v1',
        'server_time' => now()->toIso8601String(),
    ]));

    Route::get('/config', [AppConfigAndTelemetryController::class, 'config']);
    Route::get('/packages', [PackageController::class, 'index']);
    Route::post('/telemetry/events', [AppConfigAndTelemetryController::class, 'ingestEvents'])->middleware('throttle:60,1');

    // Mobile Authentication (rate limited)
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    // Authenticated & Active Mobile Endpoints
    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Upgrade Requests (Manual Payment via WhatsApp)
        Route::get('/upgrade-requests', [PackageController::class, 'myUpgradeRequests']);
        Route::post('/upgrade-requests', [PackageController::class, 'storeUpgradeRequest']);

        // Master Pricebook Sync
        Route::get('/pricebook', [PricebookController::class, 'index']);

        // Projects & Quick Calc Sync
        Route::get('/projects', [ProjectSyncController::class, 'index']);
        Route::post('/projects/sync', [ProjectSyncController::class, 'syncProjects']);
        Route::delete('/projects/{clientUuid}', [ProjectSyncController::class, 'destroyProject']);
        Route::post('/quick-calc/sync', [ProjectSyncController::class, 'syncQuickCalc']);
    });
});
