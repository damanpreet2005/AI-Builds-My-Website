<?php

use App\Http\Controllers\BusinessController;
use App\Http\Controllers\FactController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SourceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ProjectController::class, 'index'])->name('home');
Route::get('/new', [ProjectController::class, 'create'])->name('projects.create');
Route::post('/projects', [ProjectController::class, 'store'])->middleware('throttle:20,1')->name('projects.store');

Route::prefix('/projects/{project}')->group(function () {
    Route::get('/', [ProjectController::class, 'show'])->name('projects.show');
    Route::delete('/', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::post('/sources', [SourceController::class, 'store'])->middleware('throttle:30,1')->name('sources.store');
    Route::post('/sources/{source}/retry', [SourceController::class, 'retry'])->middleware('throttle:10,1')->name('sources.retry');
    Route::post('/sources/{source}/paste', [SourceController::class, 'paste'])->name('sources.paste');
    Route::delete('/sources/{source}', [SourceController::class, 'destroy'])->name('sources.destroy');
    Route::get('/sources/{source}/file', [SourceController::class, 'file'])->name('sources.file');

    Route::get('/business', [BusinessController::class, 'show'])->name('business.show');
    Route::post('/business/search', [BusinessController::class, 'search'])->middleware('throttle:10,1')->name('business.search');
    Route::post('/business/select', [BusinessController::class, 'select'])->middleware('throttle:10,1')->name('business.select');
    Route::post('/business/manual', [BusinessController::class, 'manual'])->middleware('throttle:10,1')->name('business.manual');
    Route::delete('/business/select', [BusinessController::class, 'unselect'])->name('business.unselect');

    Route::get('/facts', [FactController::class, 'show'])->name('facts.show');
    Route::post('/facts/extract', [FactController::class, 'extract'])->middleware('throttle:10,1')->name('facts.extract');
    Route::post('/facts', [FactController::class, 'store'])->name('facts.store');
    Route::post('/facts/confirm', [FactController::class, 'confirm'])->name('facts.confirm');
    Route::patch('/facts/{fact}', [FactController::class, 'update'])->name('facts.update');
    Route::delete('/facts/{fact}', [FactController::class, 'destroy'])->name('facts.destroy');
    Route::post('/questions/{question}', [FactController::class, 'answer'])->name('questions.answer');

    Route::get('/site', [SiteController::class, 'show'])->name('site.show');
    Route::post('/site/generate', [SiteController::class, 'generate'])->middleware('throttle:10,1')->name('site.generate');
    Route::patch('/site/design', [SiteController::class, 'design'])->name('site.design');
    Route::patch('/site/sections/{section}', [SiteController::class, 'updateSection'])->name('site.sections.update');
    Route::post('/site/sections/{section}/regenerate', [SiteController::class, 'regenerate'])->middleware('throttle:20,1')->name('site.sections.regenerate');
    Route::post('/site/undo', [SiteController::class, 'undo'])->name('site.undo');
    Route::post('/site/publish', [SiteController::class, 'publish'])->name('site.publish');
    Route::delete('/site/publish', [SiteController::class, 'unpublish'])->name('site.unpublish');
});

// Published websites (public).
Route::get('/s/{slug}', [SiteController::class, 'public'])->where('slug', '[a-z0-9-]+')->name('site.public');
Route::get('/s/{slug}/photos/{source}/file', [SiteController::class, 'publicPhoto'])->where(['slug' => '[a-z0-9-]+', 'source' => '[0-9]+'])->name('site.photo');
