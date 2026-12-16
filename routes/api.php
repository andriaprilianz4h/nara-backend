<?php

use App\Domains\Access\AccessController;
use App\Domains\Access\Controllers\UserController;
use App\Domains\Audit\AuditController;
use App\Domains\Counseling\ConsultationController;
use App\Domains\Counseling\CounselingTopicController;
use App\Domains\Counseling\StoryController;
use App\Domains\Dashboard\StudentDashboardController;
use App\Domains\Education\PublicEducationController;
use App\Domains\Identity\Controllers\AuthController;
use App\Domains\Identity\Controllers\RecoveryController;
use App\Domains\Identity\MeController;
use App\Domains\Reporting\AnonymousReportController;
use App\Domains\Reporting\ReferenceController;
use App\Domains\Reporting\ReportTrackingController;
use App\Domains\Reporting\RoutingAdministrationController;
use App\Domains\Reporting\StudentReportController;
use App\Domains\School\ProfileController;
use App\Http\Middleware\ActiveSession;
use App\Http\Middleware\ResolveSchoolContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('health', fn () => response()->json(['data' => ['status' => 'ok']]));
Route::get('education/categories', [PublicEducationController::class, 'categories'])->middleware(ResolveSchoolContext::class);
Route::get('education', [PublicEducationController::class, 'index'])->middleware(ResolveSchoolContext::class);
Route::get('education/{id}', [PublicEducationController::class, 'show'])->middleware(ResolveSchoolContext::class)->whereUuid('id');
Route::get('faq', [PublicEducationController::class, 'faqs'])->middleware(ResolveSchoolContext::class);
Route::get('reports/references', ReferenceController::class)->middleware(ResolveSchoolContext::class);
Route::get('reporting/readiness', [RoutingAdministrationController::class, 'publicReadiness'])->middleware(ResolveSchoolContext::class);
Route::get('school/profile', ProfileController::class)->middleware(ResolveSchoolContext::class);
Route::get('counseling/topics', CounselingTopicController::class)->middleware(ResolveSchoolContext::class);
Route::patch('school/profile', [ProfileController::class, 'update'])->middleware([ResolveSchoolContext::class.':session', EnsureFrontendRequestsAreStateful::class, 'auth:sanctum', ActiveSession::class]);
Route::post('auth/login', [AuthController::class, 'login'])->middleware([ResolveSchoolContext::class.':login', EnsureFrontendRequestsAreStateful::class]);
Route::middleware([ResolveSchoolContext::class.':session', EnsureFrontendRequestsAreStateful::class, 'auth:sanctum', ActiveSession::class])->group(function (): void {
    Route::get('me', MeController::class);
    Route::get('audit/events', AuditController::class);
    Route::get('me/permissions', [AccessController::class, 'permissions']);
    Route::get('me/navigation', [AccessController::class, 'navigation']);
    Route::get('stories/readiness', [StoryController::class, 'readiness'])->name('stories.readiness');
    Route::get('users', [UserController::class, 'index']);
    Route::get('users/{id}', [UserController::class, 'show'])->whereUuid('id');
    Route::get('users/{id}/roles', [UserController::class, 'roles'])->whereUuid('id');
    Route::get('teams', [RoutingAdministrationController::class, 'teams']);
    Route::get('teams/{id}', [RoutingAdministrationController::class, 'showTeam'])->whereUuid('id');
    Route::get('teams/{id}/members', [RoutingAdministrationController::class, 'members'])->whereUuid('id');
    Route::get('routing-rules', [RoutingAdministrationController::class, 'rules']);
    Route::get('routing-rules/{id}', [RoutingAdministrationController::class, 'showRule'])->whereUuid('id');
    Route::get('reporting/readiness/detail', [RoutingAdministrationController::class, 'readiness']);
    Route::get('settings', [RoutingAdministrationController::class, 'settings']);
    Route::put('users/{id}/roles', [UserController::class, 'updateRoles'])->whereUuid('id');
    Route::patch('users/{id}/state', [UserController::class, 'state'])->whereUuid('id');
});
Route::middleware([ResolveSchoolContext::class.':audited', EnsureFrontendRequestsAreStateful::class, 'auth:sanctum', ActiveSession::class])->group(function (): void {
    Route::post('reports', [StudentReportController::class, 'submit'])->middleware('throttle:report-submissions')->name('reports.confidential');
    Route::post('stories', [StoryController::class, 'create'])->middleware('throttle:report-submissions')->name('stories.create');
    Route::post('consultations', [ConsultationController::class, 'create'])->middleware('throttle:report-submissions')->name('consultations.create');
    Route::get('me/consultations', [ConsultationController::class, 'history'])->name('consultations.mine');
    Route::post('consultations/{id}/cancel', [ConsultationController::class, 'cancel'])->middleware('throttle:report-submissions')->whereUuid('id')->name('consultations.cancel');
    Route::get('me/stories', [StoryController::class, 'history']);
    Route::get('stories/{id}', [StoryController::class, 'show'])->whereUuid('id');
    Route::get('me/reports', [StudentReportController::class, 'history']);
    Route::get('me/reports/{id}', [ReportTrackingController::class, 'own'])->whereUuid('id');
    Route::get('dashboards/student', StudentDashboardController::class);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('teams', [RoutingAdministrationController::class, 'createTeam']);
    Route::patch('teams/{id}', [RoutingAdministrationController::class, 'updateTeam'])->whereUuid('id');
    Route::post('teams/{id}/members', [RoutingAdministrationController::class, 'createMember'])->whereUuid('id');
    Route::patch('teams/{id}/members/{member}', [RoutingAdministrationController::class, 'updateMember'])->whereUuid(['id', 'member']);
    Route::post('routing-rules', [RoutingAdministrationController::class, 'createRule']);
    Route::patch('routing-rules/{id}', [RoutingAdministrationController::class, 'updateRule'])->whereUuid('id');
    Route::patch('settings', [RoutingAdministrationController::class, 'updateSettings']);
});
Route::put('auth/password', [AuthController::class, 'password'])->middleware([ResolveSchoolContext::class.':password', EnsureFrontendRequestsAreStateful::class, 'auth:sanctum', ActiveSession::class]);

Route::middleware([ResolveSchoolContext::class.':recovery', EnsureFrontendRequestsAreStateful::class, 'throttle:recovery'])->group(function (): void {
    Route::post('auth/activate', [RecoveryController::class, 'consume'])->name('activation.consume');
    Route::post('auth/forgot-password', [RecoveryController::class, 'forgot'])->name('password.forgot');
    Route::post('auth/reset-password', [RecoveryController::class, 'consume'])->name('password.consume');
    Route::post('users/{id}/activation', [RecoveryController::class, 'issue'])->whereUuid('id')->middleware(['auth:sanctum', ActiveSession::class])->name('activation.issue');
});
Route::post('anonymous/reports', AnonymousReportController::class)
    ->middleware([ResolveSchoolContext::class.':anonymous', 'throttle:report-submissions'])->name('reports.anonymous');
Route::post('anonymous/track', [ReportTrackingController::class, 'anonymous'])
    ->middleware([ResolveSchoolContext::class.':anonymous', 'throttle:report-tracking'])->name('reports.track');
