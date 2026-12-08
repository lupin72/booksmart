<?php

use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\CurrentWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('bookmarks', [BookmarkController::class, 'index'])->name('bookmarks.index');
    Route::post('bookmarks', [BookmarkController::class, 'store'])->name('bookmarks.store');
    Route::get('bookmarks/{bookmark}', [BookmarkController::class, 'show'])->name('bookmarks.show');

    Route::put('current-workspace', [CurrentWorkspaceController::class, 'update'])->name('current-workspace.update');
});

require __DIR__.'/settings.php';
