<?php

use App\Domains\Access\AccessController;
use App\Domains\Identity\Controllers\AuthController;
use App\Domains\Identity\Controllers\RecoveryController;
use App\Domains\Identity\MeController;
use App\Domains\School\ProfileController;
use App\Http\Middleware\ActiveSession;
use App\Http\Middleware\ResolveSchoolContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('health', fn () => response()->json(['data' => ['status' => 'ok']]));
Route::get('school/profile', ProfileController::class)->middleware(ResolveSchoolContext::class);
Route::post('auth/login', [AuthController::class, 'login'])->middleware([ResolveSchoolContext::class.':login', EnsureFrontendRequestsAreStateful::class]);
Route::middleware([ResolveSchoolContext::class.':session', EnsureFrontendRequestsAreStateful::class, 'auth:sanctum', ActiveSession::class])->group(function (): void {
    Route::get('me', MeController::class);
    Route::get('me/permissions', [AccessController::class, 'permissions']);
    Route::get('me/navigation', [AccessController::class, 'navigation']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
});
Route::put('auth/password', [AuthController::class, 'password'])->middleware([ResolveSchoolContext::class.':password', EnsureFrontendRequestsAreStateful::class, 'auth:sanctum', ActiveSession::class]);

Route::middleware([ResolveSchoolContext::class.':recovery', EnsureFrontendRequestsAreStateful::class, 'throttle:recovery'])->group(function (): void {
    Route::post('auth/activate', [RecoveryController::class, 'consume'])->name('activation.consume');
    Route::post('auth/forgot-password', [RecoveryController::class, 'forgot'])->name('password.forgot');
    Route::post('auth/reset-password', [RecoveryController::class, 'consume'])->name('password.consume');
    Route::post('users/{id}/activation', [RecoveryController::class, 'issue'])->whereUuid('id')->middleware(['auth:sanctum', ActiveSession::class])->name('activation.issue');
});
