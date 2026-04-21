<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AllowBlockController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\OpsReviewController;
use App\Http\Controllers\Api\AdminAuditController;
use App\Http\Controllers\Api\AdminBackupController;
use App\Http\Controllers\Api\AdminRoleController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\PermissionGrantController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\ServiceTierController;
use App\Http\Controllers\Api\TrainingAssetController;
use App\Http\Controllers\Api\TrajectoryController;

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);

    // Recovery endpoints are unauthenticated but rate-limited to prevent brute force.
    Route::middleware(['throttle:5,15'])->group(function () {
        Route::post('recover/start',  [AuthController::class, 'recoverStart']);
        Route::post('recover/verify', [AuthController::class, 'recoverVerify']);
    });

    Route::middleware(['auth:sanctum', 'token.skew', 'active.session', 'tenancy', 'bind.tenant'])->group(function () {
        Route::post('logout',               [AuthController::class, 'logout']);
        Route::post('change-password',      [AuthController::class, 'changePassword']);
        Route::get('me',                    [AuthController::class, 'me']);
        Route::post('admin-reset/{userId}', [AuthController::class, 'adminReset']);
        Route::post('admin-unlock/{userId}', [AuthController::class, 'adminUnlock']);

        // Authenticated users manage their own recovery security questions.
        Route::get('security-questions',  [AuthController::class, 'listSecurityQuestions']);
        Route::post('security-questions', [AuthController::class, 'setSecurityQuestions']);
    });
});

Route::middleware(['auth:sanctum', 'token.skew', 'active.session', 'tenancy', 'bind.tenant'])->group(function () {
    Route::post('/locations',      [LocationController::class, 'store']);
    Route::get('/locations/{id}',  [LocationController::class, 'show']);

    Route::post('/permission-grants',           [PermissionGrantController::class, 'store']);
    Route::post('/permission-grants/{id}:revoke', [PermissionGrantController::class, 'revoke']);

    Route::post('/delivery-requests',             [DeliveryController::class, 'store']);
    Route::post('/delivery-requests/{id}:assign', [DeliveryController::class, 'assign']);
    Route::post('/delivery-requests/{id}:cancel', [DeliveryController::class, 'cancel']);
    Route::post('/stops/{stopId}/checkins',        [DeliveryController::class, 'checkin']);
    Route::post('/checkins/photos',               [DeliveryController::class, 'uploadPhoto']);

    Route::post('/delivery-requests/{id}/evaluations', [EvaluationController::class, 'submit']);
    Route::get('/evaluations/{id}',                    [EvaluationController::class, 'showMine']);

    Route::get('/delivery-requests/{id}/trajectory',   [TrajectoryController::class, 'index']);

    Route::get('/service-tiers',       [ServiceTierController::class, 'index']);
    Route::post('/service-tiers',      [ServiceTierController::class, 'store']);
    Route::put('/service-tiers/{id}',  [ServiceTierController::class, 'update']);

    Route::get('/allow-block',         [AllowBlockController::class, 'index']);
    Route::post('/allow-block',        [AllowBlockController::class, 'store']);
    Route::delete('/allow-block/{id}', [AllowBlockController::class, 'destroy']);

    Route::post('/training/assets',             [TrainingAssetController::class, 'upload']);
    Route::get('/training/assets/{uuid}',       [TrainingAssetController::class, 'show']);

    Route::get('/analytics/summary', [AnalyticsController::class, 'summary']);

    Route::prefix('ops')->group(function () {
        Route::get('/review-queue',              [OpsReviewController::class, 'index']);
        Route::post('/review-queue/{id}:claim',   [OpsReviewController::class, 'claim']);
        Route::post('/review-queue/{id}:dismiss', [OpsReviewController::class, 'dismiss']);
        Route::post('/review-queue/{id}:action',  [OpsReviewController::class, 'action']);
    });

    Route::post('/questions',                       [QuestionController::class, 'store']);
    Route::put('/questions/{id}',                   [QuestionController::class, 'update']);
    Route::post('/questions/{id}:publish',          [QuestionController::class, 'publish']);
    Route::post('/questions/{id}:offline',          [QuestionController::class, 'offline']);
    Route::post('/questions/imports',               [QuestionController::class, 'importUpload']);
    Route::post('/questions/imports/{id}:confirm',  [QuestionController::class, 'importConfirm']);
    Route::post('/questions/imports/{id}:discard',  [QuestionController::class, 'importDiscard']);
    Route::get('/questions/exports',                [QuestionController::class, 'export']);

    Route::prefix('admin')->group(function () {
        Route::get('/audit/logs',                   [AdminAuditController::class, 'index']);
        Route::post('/audit/logs:export',           [AdminAuditController::class, 'export']);

        Route::get('/backups',                      [AdminBackupController::class, 'index']);
        Route::post('/backups:dump',                [AdminBackupController::class, 'dump']);
        Route::post('/backups/{id}/restore:stage',  [AdminBackupController::class, 'stage']);
        Route::post('/backups/{id}/restore:commit', [AdminBackupController::class, 'commit']);

        Route::get('/roles',                             [AdminRoleController::class, 'index']);
        Route::post('/roles',                            [AdminRoleController::class, 'store']);
        Route::post('/users/{userId}/roles',             [AdminRoleController::class, 'assign']);
        Route::delete('/users/{userId}/roles/{roleId}',  [AdminRoleController::class, 'unassign']);
    });
});
