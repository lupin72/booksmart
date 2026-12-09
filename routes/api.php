<?php

use App\Http\Controllers\Api\BookmarkController;
use App\Http\Controllers\Api\BookmarkTagController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\TokenController;
use Illuminate\Support\Facades\Route;

/*
| The public API (docs/api.md). Every route needs an API Token (Bearer) and
| acts in the token's Workspace; each one also needs the ability named here.
*/

Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::get('token', TokenController::class)->name('api.token');

    Route::post('bookmarks', [BookmarkController::class, 'store'])->middleware('abilities:bookmarks:capture')->name('api.bookmarks.store');
    Route::get('bookmarks', [BookmarkController::class, 'index'])->middleware('abilities:bookmarks:read')->name('api.bookmarks.index');
    Route::get('bookmarks/{bookmark}', [BookmarkController::class, 'show'])->middleware('abilities:bookmarks:read')->name('api.bookmarks.show');

    Route::post('bookmarks/{bookmark}/tags', [BookmarkTagController::class, 'store'])->middleware('abilities:bookmarks:tag')->name('api.bookmarks.tags.store');
    Route::delete('bookmarks/{bookmark}/tags/{tag}', [BookmarkTagController::class, 'destroy'])
        ->where('tag', '.+')
        ->middleware('abilities:bookmarks:tag')
        ->name('api.bookmarks.tags.destroy');

    Route::delete('bookmarks/{bookmark}', [BookmarkController::class, 'destroy'])->middleware('abilities:bookmarks:delete')->name('api.bookmarks.destroy');

    Route::get('search', SearchController::class)->middleware('abilities:search')->name('api.search');
});
