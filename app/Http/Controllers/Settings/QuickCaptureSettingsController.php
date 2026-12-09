<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How to Capture from outside the app: the bookmarklet to drag to the
 * browser's bookmarks bar, and how to install the app on a phone so it
 * appears in the share sheet.
 */
class QuickCaptureSettingsController extends Controller
{
    public function __invoke(): Response
    {
        $capture = route('quick-capture');

        return Inertia::render('settings/quick-capture', [
            'bookmarklet' => "javascript:(()=>{location.href='{$capture}?url='+encodeURIComponent(location.href)})()",
        ]);
    }
}
