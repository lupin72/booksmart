<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * The Web App Manifest that makes Booksmart an installable PWA and registers
 * it as a Web Share Target: links shared to it from any phone app open the
 * Quick Capture route.
 */
class WebManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => config('app.name'),
            'short_name' => config('app.name'),
            'id' => '/',
            'start_url' => '/bookmarks',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#ffffff',
            'icons' => [
                ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
            'share_target' => [
                'action' => '/capture',
                'method' => 'GET',
                'params' => ['title' => 'title', 'text' => 'text', 'url' => 'url'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }
}
