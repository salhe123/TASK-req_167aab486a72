<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Api\QuestionController;
use Illuminate\Support\Facades\Route;
use App\Livewire\Attorney\RequestsIndex;
use App\Livewire\Attorney\RequestCreate;
use App\Livewire\Attorney\EvaluateDelivery;
use App\Livewire\Courier\MyRoutes;
use App\Livewire\Operations\Dispatch;
use App\Livewire\Operations\ReviewQueue;
use App\Livewire\Operations\Questions;
use App\Livewire\Operations\AllowBlock;
use App\Livewire\Operations\ServiceTiers;
use App\Livewire\Administrator\Users;
use App\Livewire\Administrator\Roles;
use App\Livewire\Administrator\AuditLog;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/login',  [LoginController::class, 'showForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

Route::get('/health',       [HealthController::class, 'up']);
Route::get('/health/ready', [HealthController::class, 'ready']);

// Always require authentication; admin role required in all environments.
Route::get('/metrics', [HealthController::class, 'metrics'])
    ->middleware(['auth', 'role:Administrator']);

Route::middleware(['auth', 'active.session.web', 'tenancy', 'bind.tenant'])->group(function () {
    // Attorney routes
    Route::middleware(['role:Attorney,Operations,Administrator'])->group(function () {
        Route::get('/requests',                RequestsIndex::class)->name('attorney.requests');
        Route::get('/requests/new',            RequestCreate::class)->name('attorney.requests.new');
        Route::get('/requests/{requestId}/evaluate', EvaluateDelivery::class)->name('attorney.requests.evaluate');
    });

    // Courier routes
    Route::middleware(['role:Courier,Operations,Administrator'])->group(function () {
        Route::get('/my-routes', MyRoutes::class)->name('courier.routes');
    });

    // Operations routes
    Route::middleware(['role:Operations,Administrator'])->group(function () {
        Route::get('/dispatch',        Dispatch::class)->name('ops.dispatch');
        Route::get('/review-queue',    ReviewQueue::class)->name('ops.review');
        Route::get('/questions',       Questions::class)->name('ops.questions');
        Route::get('/questions/export', [QuestionController::class, 'export'])->name('ops.questions.export');
        Route::get('/allow-block',     AllowBlock::class)->name('ops.allow_block');
        Route::get('/service-tiers',   ServiceTiers::class)->name('ops.service_tiers');
    });

    // Administrator routes
    Route::middleware(['role:Administrator'])->group(function () {
        Route::get('/admin/users',  Users::class)->name('admin.users');
        Route::get('/admin/roles',  Roles::class)->name('admin.roles');
        Route::get('/admin/audit',  AuditLog::class)->name('admin.audit');
    });
});
