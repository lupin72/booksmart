<?php

use App\Http\Controllers\Settings\ApiTokenController;
use App\Http\Controllers\Settings\InvitationController;
use App\Http\Controllers\Settings\PluginController;
use App\Http\Controllers\Settings\PluginExportController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\ProviderCredentialsController;
use App\Http\Controllers\Settings\QuickCaptureSettingsController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TemplateController;
use App\Http\Controllers\Settings\UsageController;
use App\Http\Controllers\Settings\WorkspaceController;
use App\Http\Controllers\Settings\WorkspaceMembersController;
use Booksmart\Contracts\ContentType;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    Route::get('settings/quick-capture', QuickCaptureSettingsController::class)->name('quick-capture-settings.show');

    Route::get('settings/api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::post('settings/api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
    Route::delete('settings/api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('api-tokens.destroy');
});

// Owner-only settings of the current Workspace. Every route here is listed in
// tests/Feature/Identity/OwnerOnlyRoutesTest.php.
Route::middleware(['auth', 'verified', 'owner'])->group(function () {
    Route::get('settings/members', [WorkspaceMembersController::class, 'index'])->name('members.index');
    Route::patch('settings/members/{member}', [WorkspaceMembersController::class, 'update'])->whereNumber('member')->name('members.update');
    Route::delete('settings/members/{member}', [WorkspaceMembersController::class, 'destroy'])->whereNumber('member')->name('members.destroy');

    Route::post('settings/invitations', [InvitationController::class, 'store'])->name('invitations.store');
    Route::delete('settings/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

    Route::get('settings/templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::put('settings/templates/{contentType}', [TemplateController::class, 'update'])
        ->whereIn('contentType', array_column(ContentType::cases(), 'value'))
        ->name('templates.update');
    Route::post('settings/templates/reprocess', [TemplateController::class, 'reprocess'])->name('templates.reprocess');
    Route::put('settings/workspace-language', [TemplateController::class, 'updateLanguage'])->name('workspace-language.update');
    Route::get('settings/provider-credentials', [ProviderCredentialsController::class, 'index'])->name('provider-credentials.index');
    Route::put('settings/provider-credentials/{provider}', [ProviderCredentialsController::class, 'update'])->name('provider-credentials.update');
    Route::delete('settings/provider-credentials/{provider}', [ProviderCredentialsController::class, 'destroy'])->name('provider-credentials.destroy');

    Route::get('settings/usage', [UsageController::class, 'index'])->name('usage.index');

    Route::get('settings/plugins', [PluginController::class, 'index'])->name('plugins.index');
    Route::put('settings/plugins/{plugin}/enabled', [PluginController::class, 'updateEnabled'])->name('plugins.enabled.update');
    Route::put('settings/plugins/{plugin}/settings', [PluginController::class, 'updateSettings'])->name('plugins.settings.update');
    Route::get('settings/plugins/{plugin}/exports/{exporter}', PluginExportController::class)->name('plugins.exports.download');

    Route::get('settings/workspace', [WorkspaceController::class, 'edit'])->name('workspace.edit');
    Route::delete('settings/workspace', [WorkspaceController::class, 'destroy'])->name('workspace.destroy');
    Route::post('settings/workspace/export', [WorkspaceController::class, 'export'])
        ->middleware('throttle:3,10')
        ->name('workspace.export');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
