<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessFileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\ResearchVerificationController;
use App\Http\Controllers\SectionImageController;
use App\Http\Controllers\SectionRegenerationController;
use App\Http\Controllers\WebsiteBuilderController;
use App\Http\Controllers\WebsiteGenerationController;
use App\Http\Controllers\WebsitePublishController;
use App\Http\Controllers\WebsiteVersionController;
use Illuminate\Support\Facades\Route;

// Public Landing & Published Websites
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::get('/sites/{slug}', [PublicSiteController::class, 'show'])->name('sites.show');
Route::get('/sites/{slug}/media/{file}', [PublicSiteController::class, 'media'])->name('sites.media');

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');

    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

// Authenticated Workspace Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('businesses', BusinessController::class);

    // Business Files (private storage)
    Route::post('/businesses/{business}/files', [BusinessFileController::class, 'store'])->name('businesses.files.store');
    Route::post('/businesses/{business}/files/{file}/replace', [BusinessFileController::class, 'replace'])->name('businesses.files.replace');
    Route::post('/businesses/{business}/files/{file}/reanalyze', [BusinessFileController::class, 'reanalyze'])
        ->middleware('throttle:ai')
        ->name('businesses.files.reanalyze');
    Route::patch('/businesses/{business}/files/{file}/approve', [BusinessFileController::class, 'toggleApprove'])->name('businesses.files.approve');
    Route::get('/businesses/{business}/files/{file}/preview', [BusinessFileController::class, 'preview'])->name('businesses.files.preview');
    Route::delete('/businesses/{business}/files/{file}', [BusinessFileController::class, 'destroy'])->name('businesses.files.destroy');

    // Web Research & Fact Verification
    Route::get('/businesses/{business}/verification', [ResearchVerificationController::class, 'index'])->name('businesses.verification');
    Route::post('/businesses/{business}/research', [ResearchVerificationController::class, 'runResearch'])
        ->middleware('throttle:ai')
        ->name('businesses.research');
    Route::post('/businesses/{business}/facts', [ResearchVerificationController::class, 'addMissingFact'])->name('businesses.facts.add');
    Route::patch('/businesses/{business}/facts/{fact}', [ResearchVerificationController::class, 'updateFact'])->name('businesses.facts.update');
    Route::post('/businesses/{business}/conflicts/{conflict}/resolve', [ResearchVerificationController::class, 'resolveConflict'])->name('businesses.conflicts.resolve');

    // AI Website Generation
    Route::get('/businesses/{business}/generate', [WebsiteGenerationController::class, 'show'])->name('businesses.generate.show');
    Route::post('/businesses/{business}/generate', [WebsiteGenerationController::class, 'store'])
        ->middleware('throttle:ai')
        ->name('businesses.generate.store');

    // Website Builder, Section Editor, Regeneration & Preview
    Route::get('/websites', [WebsiteBuilderController::class, 'index'])->name('websites.index');
    Route::get('/websites/{website}/builder', [WebsiteBuilderController::class, 'edit'])->name('websites.builder');
    Route::patch('/websites/{website}/theme', [WebsiteBuilderController::class, 'updateTheme'])->name('websites.theme.update');
    Route::post('/websites/{website}/refresh-media', [WebsiteBuilderController::class, 'refreshMedia'])->name('websites.media.refresh');
    Route::get('/websites/{website}/sections/{section}', [WebsiteBuilderController::class, 'editSection'])->name('websites.sections.edit');
    Route::get('/websites/{website}/sections/{section}/images', [SectionImageController::class, 'show'])->name('websites.sections.images');
    Route::post('/websites/{website}/sections/{section}/images/upload', [SectionImageController::class, 'upload'])->name('websites.sections.images.upload');
    Route::post('/websites/{website}/sections/{section}/images/select-existing', [SectionImageController::class, 'selectExisting'])->name('websites.sections.images.existing');
    Route::get('/websites/{website}/sections/{section}/images/search', [SectionImageController::class, 'searchStock'])->name('websites.sections.images.search');
    Route::post('/websites/{website}/sections/{section}/images/select-stock', [SectionImageController::class, 'selectStock'])->name('websites.sections.images.stock');
    Route::patch('/websites/{website}/sections/{section}/images/{media}/adjust', [SectionImageController::class, 'adjust'])->name('websites.sections.images.adjust');
    Route::delete('/websites/{website}/sections/{section}/images/{media}/adjust', [SectionImageController::class, 'resetAdjustments'])->name('websites.sections.images.adjust.reset');
    Route::delete('/websites/{website}/sections/{section}/images', [SectionImageController::class, 'remove'])->name('websites.sections.images.remove');
    Route::patch('/websites/{website}/sections/{section}', [WebsiteBuilderController::class, 'updateSection'])->name('websites.sections.update');
    Route::patch('/websites/{website}/sections/{section}/visibility', [WebsiteBuilderController::class, 'toggleVisibility'])->name('websites.sections.visibility');
    Route::get('/websites/{website}/preview', [WebsiteBuilderController::class, 'preview'])->name('websites.preview');
    Route::get('/websites/{website}/preview-frame', [WebsiteBuilderController::class, 'previewFrame'])->name('websites.preview.frame');

    Route::post('/websites/{website}/sections/{section}/regenerate', [SectionRegenerationController::class, 'regenerate'])
        ->middleware('throttle:ai')
        ->name('websites.sections.regenerate');
    Route::post('/websites/{website}/sections/{section}/accept', [SectionRegenerationController::class, 'accept'])->name('websites.sections.accept');
    Route::post('/websites/{website}/sections/{section}/reject', [SectionRegenerationController::class, 'reject'])->name('websites.sections.reject');

    // Version History & Publishing
    Route::get('/websites/{website}/versions', [WebsiteVersionController::class, 'index'])->name('websites.versions.index');
    Route::post('/websites/{website}/versions/{version}/restore', [WebsiteVersionController::class, 'restore'])->name('websites.versions.restore');

    Route::get('/websites/{website}/publish', [WebsitePublishController::class, 'show'])->name('websites.publish.show');
    Route::post('/websites/{website}/publish', [WebsitePublishController::class, 'publish'])->name('websites.publish');
    Route::post('/websites/{website}/unpublish', [WebsitePublishController::class, 'unpublish'])->name('websites.unpublish');
});
