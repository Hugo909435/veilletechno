<?php

use App\Http\Controllers\ArticleController;
use App\Http\Controllers\ArticleTranslationController;
use App\Http\Controllers\AdminSourceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SavedArticleController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class);
Route::get('/dashboard', DashboardController::class)->name('dashboard');
Route::get('/articles/{article:slug}', [ArticleController::class, 'show'])->name('articles.show');
Route::get('/articles/{article}/translation', [ArticleTranslationController::class, 'show'])->name('articles.translation');

Route::middleware('auth')->group(function (): void {
    Route::post('/articles/{article}/save', [SavedArticleController::class, 'store'])->name('articles.save');
    Route::get('/saved', [SavedArticleController::class, 'index'])->name('saved.index');
    Route::patch('/saved/{savedArticle}', [SavedArticleController::class, 'update'])->name('saved.update');
    Route::delete('/saved/{savedArticle}', [SavedArticleController::class, 'destroy'])->name('saved.destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/sources', [AdminSourceController::class, 'index'])->name('sources.index');
    Route::post('/sources', [AdminSourceController::class, 'store'])->name('sources.store');
    Route::patch('/sources/{source}', [AdminSourceController::class, 'update'])->name('sources.update');
    Route::patch('/sources/{source}/toggle', [AdminSourceController::class, 'toggle'])->name('sources.toggle');
    Route::post('/sources/{source}/test', [AdminSourceController::class, 'test'])->name('sources.test');
    Route::delete('/sources/{source}', [AdminSourceController::class, 'destroy'])->name('sources.destroy');
});
