<?php

use App\Http\Controllers\CurrentWorkspaceController;
use App\Http\Controllers\InvitationAcceptanceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::put('current-workspace', [CurrentWorkspaceController::class, 'update'])->name('current-workspace.update');
});

Route::get('invitations/{token}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
Route::post('invitations/{token}', [InvitationAcceptanceController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('invitations.accept');

require __DIR__.'/settings.php';
