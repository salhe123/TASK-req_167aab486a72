<?php

/**
 * Smoke test: every API controller we register must be resolvable by the
 * container. Missing `use App\Http\Controllers\Controller;` imports produce
 * a fatal "Class not found" at controller instantiation time — this test
 * catches that before any route is hit.
 */

$controllers = [
    \App\Http\Controllers\Api\AllowBlockController::class,
    \App\Http\Controllers\Api\AuthController::class,
    \App\Http\Controllers\Api\DeliveryController::class,
    \App\Http\Controllers\Api\EvaluationController::class,
    \App\Http\Controllers\Api\LocationController::class,
    \App\Http\Controllers\Api\OpsReviewController::class,
    \App\Http\Controllers\Api\AdminAuditController::class,
    \App\Http\Controllers\Api\AdminBackupController::class,
    \App\Http\Controllers\Api\PermissionGrantController::class,
    \App\Http\Controllers\Api\QuestionController::class,
    \App\Http\Controllers\Api\ServiceTierController::class,
    \App\Http\Controllers\Api\TrainingAssetController::class,
    \App\Http\Controllers\Api\TrajectoryController::class,
];

foreach ($controllers as $class) {
    it("resolves {$class} from the container", function () use ($class) {
        $instance = app($class);
        expect($instance)->toBeInstanceOf($class);
        // Confirm it inherits from the base Controller (catches missing `use`).
        expect($instance)->toBeInstanceOf(\App\Http\Controllers\Controller::class);
    });
}
