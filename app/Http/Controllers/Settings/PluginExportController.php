<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use App\Identity\Read\PluginExports;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Owner-only: downloads the current Workspace's export written by an
 * enabled Plugin's BookmarkExporter.
 */
class PluginExportController extends Controller
{
    public function __invoke(string $plugin, string $exporter, CurrentWorkspace $currentWorkspace, PluginExports $exports): BinaryFileResponse
    {
        $bookmarkExporter = $exports->find($currentWorkspace->id(), $plugin, $exporter) ?? throw new NotFoundHttpException;

        $file = $bookmarkExporter->export($currentWorkspace->id()->value);

        return response()
            ->download($file->path, $file->fileName, ['Content-Type' => $file->mimeType])
            ->deleteFileAfterSend();
    }
}
