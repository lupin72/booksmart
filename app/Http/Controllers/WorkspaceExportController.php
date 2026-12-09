<?php

namespace App\Http\Controllers;

use App\Identity\Domain\Role;
use App\Identity\Infrastructure\WorkspaceExports;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\ConnectionInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Downloads a Workspace export from the emailed, signed and time-limited
 * link; only for an Owner of the exported Workspace (404 for anyone else).
 */
class WorkspaceExportController extends Controller
{
    public function __invoke(string $export, #[CurrentUser] User $user, WorkspaceExports $exports, ConnectionInterface $db): StreamedResponse
    {
        $found = $exports->find($export);

        if ($found === null || $found->completed_at === null) {
            throw new NotFoundHttpException;
        }

        $isOwner = $db->table('workspace_members')
            ->where('workspace_id', $found->workspace_id)
            ->where('user_id', $user->id)
            ->where('role', Role::Owner->value)
            ->exists();

        $disk = $exports->disk($found);

        if (! $isOwner || ! $disk->exists($found->path)) {
            throw new NotFoundHttpException;
        }

        return $disk->download($found->path, 'booksmart-export-'.now()->format('Y-m-d').'.zip', [
            'Content-Type' => 'application/zip',
        ]);
    }
}
