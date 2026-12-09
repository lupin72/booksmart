<?php

use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\BookmarkMarkController;
use App\Http\Controllers\BookmarkNoteController;
use App\Http\Controllers\BookmarkOriginalController;
use App\Http\Controllers\BookmarkProcessingController;
use App\Http\Controllers\BookmarkTagController;
use App\Http\Controllers\ConnectExtensionController;
use App\Http\Controllers\CurrentWorkspaceController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InvitationAcceptanceController;
use App\Http\Controllers\QuickCaptureController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\WebManifestController;
use App\Http\Controllers\WorkspaceExportController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::get('manifest.webmanifest', WebManifestController::class)->name('web-manifest');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('capture', QuickCaptureController::class)->name('quick-capture');

    Route::get('bookmarks', [BookmarkController::class, 'index'])->name('bookmarks.index');
    Route::post('bookmarks', [BookmarkController::class, 'store'])->name('bookmarks.store');
    Route::get('bookmarks/{bookmark}', [BookmarkController::class, 'show'])->name('bookmarks.show');
    Route::delete('bookmarks/{bookmark}', [BookmarkController::class, 'destroy'])->name('bookmarks.destroy');
    Route::get('bookmarks/{bookmark}/original', BookmarkOriginalController::class)->name('bookmarks.original');
    Route::post('bookmarks/{bookmark}/retry', [BookmarkProcessingController::class, 'retry'])->name('bookmarks.retry');
    Route::post('bookmarks/{bookmark}/reprocess', [BookmarkProcessingController::class, 'reprocess'])->name('bookmarks.reprocess');
    Route::put('bookmarks/{bookmark}/favourite', [BookmarkMarkController::class, 'favourite'])->name('bookmarks.favourite.store');
    Route::delete('bookmarks/{bookmark}/favourite', [BookmarkMarkController::class, 'unfavourite'])->name('bookmarks.favourite.destroy');
    Route::put('bookmarks/{bookmark}/read', [BookmarkMarkController::class, 'read'])->name('bookmarks.read.store');
    Route::delete('bookmarks/{bookmark}/read', [BookmarkMarkController::class, 'unread'])->name('bookmarks.read.destroy');
    Route::put('bookmarks/{bookmark}/note', BookmarkNoteController::class)->name('bookmarks.note.update');
    Route::post('bookmarks/{bookmark}/tags', [BookmarkTagController::class, 'store'])->name('bookmarks.tags.store');
    Route::delete('bookmarks/{bookmark}/tags/{tag}', [BookmarkTagController::class, 'destroy'])
        ->where('tag', '.+')
        ->name('bookmarks.tags.destroy');

    Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
    Route::post('imports/{import}/cancel', [ImportController::class, 'cancel'])->name('imports.cancel');

    Route::get('search', SearchController::class)->name('search');

    Route::put('current-workspace', [CurrentWorkspaceController::class, 'update'])->name('current-workspace.update');

    Route::get('connect-extension', [ConnectExtensionController::class, 'show'])->name('connect-extension.show');
    Route::post('connect-extension', [ConnectExtensionController::class, 'approve'])->name('connect-extension.approve');
    Route::post('connect-extension/deny', [ConnectExtensionController::class, 'deny'])->name('connect-extension.deny');
});

// The emailed, time-limited link to a Workspace export (Owners of that Workspace only).
Route::get('workspace-exports/{export}', WorkspaceExportController::class)
    ->middleware(['auth', 'signed'])
    ->name('workspace-exports.download');

Route::get('invitations/{token}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
Route::post('invitations/{token}', [InvitationAcceptanceController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('invitations.accept');

require __DIR__.'/settings.php';
