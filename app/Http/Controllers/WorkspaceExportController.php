<?php

namespace App\Http\Controllers;

use App\Identity\Infrastructure\WorkspaceExports;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Downloads a Workspace export from the emailed, signed and time-limited
 * link; only for an Owner of the exported Workspace (404 for anyone else).
 */
class WorkspaceExportController extends Controller
{
    public function __invoke(string $export, #[CurrentUser] User $user, WorkspaceExports $exports): StreamedResponse
    {
        $found = $exports->downloadableBy($export, $user->id);

        if ($found === null || ! $exports->disk($found)->exists($found->path)) {
            throw new NotFoundHttpException;
        }

        return $exports->disk($found)->download($found->path, 'booksmart-export-'.now()->format('Y-m-d').'.zip', [
            'Content-Type' => 'application/zip',
        ]);
    }
}
