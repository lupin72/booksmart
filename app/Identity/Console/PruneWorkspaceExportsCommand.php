<?php

namespace App\Identity\Console;

use App\Identity\Infrastructure\WorkspaceExports;
use Illuminate\Console\Command;

/**
 * Deletes the Workspace export archives whose download link has expired
 * (booksmart.exports.link_ttl_minutes). Scheduled hourly.
 */
class PruneWorkspaceExportsCommand extends Command
{
    protected $signature = 'booksmart:prune-exports';

    protected $description = 'Delete Workspace export archives whose download link has expired';

    public function handle(WorkspaceExports $exports): int
    {
        $pruned = $exports->prune(now());

        $this->info("Deleted {$pruned} expired Workspace export(s).");

        return self::SUCCESS;
    }
}
