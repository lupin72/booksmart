<?php

use App\Http\Controllers\CurrentWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::put('current-workspace', [CurrentWorkspaceController::class, 'update'])->name('current-workspace.update');
});

require __DIR__.'/settings.php';
