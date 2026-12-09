<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How to Capture from outside the app: the bookmarklet to drag to the
 * browser's bookmarks bar, and how to install the app on a phone so it
 * appears in the share sheet.
 */
class QuickCaptureSettingsController extends Controller
{
    /**
     * The bookmarklet runs on the page being saved, so its request to Quick
     * Capture is cross-site: its address is signed for this Member, which
     * lets it Capture without the confirmation other sites' links get.
     */
    public function __invoke(#[CurrentUser] User $user): Response
    {
        $capture = URL::signedRoute('quick-capture', ['member' => $user->id]);

        return Inertia::render('settings/quick-capture', [
            'bookmarklet' => "javascript:(()=>{location.href='{$capture}&url='+encodeURIComponent(location.href)})()",
        ]);
    }
}
