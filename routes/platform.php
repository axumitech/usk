<?php

use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformAccountController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformAdministratorController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformBrandingController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformInstitutionController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformLogController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformModuleController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformMonitoringController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformNotificationController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformOperationsController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformOverviewController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformSecurityController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformSettingsController;
use App\Modules\Platform\Infrastructure\Http\Controllers\PlatformSupportAccessController;
use Illuminate\Support\Facades\Route;

/*
 * Console plateforme (super administrateur), incluse dans le groupe `dashboard.` de routes/application.php :
 * elle hérite de auth, verified, RestrictPlatformWorkspace, RequireTwoFactorEnrollment et RequireRecentTwoFactor.
 * Toute route d'écriture doit figurer dans security.mfa.step_up_routes (vérifié par PlatformStepUpCoverageTest).
 */
Route::prefix('platform')->name('platform.')->middleware(['role:super-admin', 'can:view platform'])->group(function () {
    Route::get('/', PlatformOverviewController::class)->name('index');

    Route::middleware('can:configure platform institution')->controller(PlatformInstitutionController::class)->group(function () {
        Route::get('/institution', 'edit')->name('institution.edit');
        Route::put('/institution', 'update')->name('institution');
        Route::post('/institution/status', 'status')->middleware(['can:manage platform institutions', 'throttle:5,1'])->name('institution.status');
    });

    Route::middleware('can:manage platform branding')->controller(PlatformBrandingController::class)->group(function () {
        Route::get('/branding', 'index')->name('branding');
        Route::put('/branding/draft', 'draft')->middleware('throttle:20,1')->name('branding.draft');
        Route::post('/branding/publish', 'publish')->middleware('throttle:10,1')->name('branding.publish');
        Route::post('/branding/rollback', 'rollback')->middleware('throttle:10,1')->name('branding.rollback');
    });

    Route::middleware('can:configure platform settings')->controller(PlatformSettingsController::class)->group(function () {
        Route::get('/settings', 'index')->name('settings');
        Route::put('/settings', 'update')->middleware('throttle:10,1')->name('settings.update');
    });

    Route::get('/modules', [PlatformModuleController::class, 'index'])->name('modules.index');
    Route::post('/modules/{module}', [PlatformModuleController::class, 'update'])->middleware(['can:maintain permission cache', 'throttle:10,1'])->name('module');

    Route::middleware('can:view platform security')->controller(PlatformSecurityController::class)->group(function () {
        Route::get('/security', 'index')->name('security');
        Route::post('/security/export', 'export')->middleware('throttle:10,1')->name('security.export');
        Route::post('/security/incidents/{incident}', 'incident')->middleware('throttle:20,1')->name('security.incident');
    });

    Route::middleware('can:supervise platform accounts')->controller(PlatformAccountController::class)->group(function () {
        Route::get('/accounts', 'index')->name('accounts.index');
        Route::get('/accounts/{account}', 'show')->whereNumber('account')->name('accounts.show');
        Route::post('/accounts/{account}/suspend', 'suspend')->whereNumber('account')->middleware('throttle:10,1')->name('accounts.suspend');
        Route::post('/accounts/{account}/reactivate', 'reactivate')->whereNumber('account')->middleware('throttle:10,1')->name('accounts.reactivate');
        Route::post('/accounts/{account}/sessions/revoke', 'revoke')->whereNumber('account')->middleware('throttle:20,1')->name('accounts.revoke');
    });

    Route::middleware('can:supervise platform accounts')->controller(PlatformSupportAccessController::class)->group(function () {
        Route::get('/support', 'index')->name('support');
        Route::post('/support', 'store')->middleware('throttle:5,1')->name('support.request');
        Route::post('/support/{grant}/end', 'end')->whereNumber('grant')->middleware('throttle:10,1')->name('support.end');
    });

    // Cloche : marquer comme lu ne change aucun réglage, donc pas de code récent exigé (exception listée dans PlatformCoverageTest).
    Route::controller(PlatformNotificationController::class)->middleware('throttle:60,1')->group(function () {
        Route::post('/notifications/read-all', 'readAll')->name('notifications.read-all');
        Route::post('/notifications/{notification}/open', 'open')->name('notifications.open');
    });

    Route::get('/monitoring', PlatformMonitoringController::class)->middleware('can:view platform monitoring')->name('monitoring');
    Route::get('/logs', PlatformLogController::class)->middleware('can:view platform monitoring')->name('logs');

    Route::middleware('can:delegate institutional administration')->controller(PlatformAdministratorController::class)->group(function () {
        Route::get('/administrators', 'index')->name('administrators.index');
        Route::post('/administrators', 'store')->middleware('throttle:5,1')->name('delegate');
    });

    Route::middleware('can:maintain permission cache')->controller(PlatformOperationsController::class)->group(function () {
        Route::get('/operations', 'index')->name('operations');
        Route::post('/permission-cache', 'refresh')->middleware('throttle:5,1')->name('refresh');
        Route::post('/backups', 'backup')->middleware(['can:operate platform backups', 'throttle:5,1'])->name('backups.request');
        Route::post('/backups/restore-tests', 'restoreTest')->middleware(['can:operate platform backups', 'throttle:10,1'])->name('backups.restore-test');
    });
});
