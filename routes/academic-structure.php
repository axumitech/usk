<?php

use App\Http\Middleware\EnsureUniversityDelegation;
use App\Http\Middleware\RequireRecentTwoFactor;
use App\Http\Middleware\RequireTwoFactorEnrollment;
use App\Http\Middleware\RestrictPlatformWorkspace;
use App\Modules\AcademicStructure\Infrastructure\Http\Controllers\DepartmentOrientationController;
use App\Modules\AcademicStructure\Infrastructure\Http\Controllers\StructureController;
use Illuminate\Support\Facades\Route;

// Mêmes gardes que le groupe dashboard de routes/application.php : espace plateforme, double authentification, délégation.
Route::prefix('dashboard/admin/academic-structure')->name('dashboard.admin.academic-structure.')->middleware(['auth', 'verified', RestrictPlatformWorkspace::class, RequireTwoFactorEnrollment::class, RequireRecentTwoFactor::class, EnsureUniversityDelegation::class])->controller(StructureController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/promotions/{promotion}/groups', 'createGroup')->name('groups.store');
    Route::put('/levels/{level}/department-options', [DepartmentOrientationController::class, 'update'])->name('department-options.update');
    Route::post('/references/{kind}/{id?}', 'reference')->where('kind', 'university|faculty-context|year-context|group-promotion|department|cycle|program|cohort|promotion')->name('references');
    Route::post('/versions/annual-batch', 'annualDrafts')->name('versions.annual-batch');
    Route::post('/versions', 'draft')->name('versions.store');
    Route::put('/versions/{version}', 'save')->name('versions.update');
    Route::post('/versions/{version}/schedule', 'draftSchedule')->name('versions.schedule');
    Route::post('/versions/{version}/levels/{level}/approve', 'approveLevel')->name('versions.levels.approve');
    Route::post('/versions/{version}/transition', 'transition')->name('versions.transition');
    Route::post('/versions/{version}/bind', 'bind')->name('versions.bind');
});
