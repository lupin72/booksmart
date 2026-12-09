<?php

namespace App\Bookmarking\Console;

use App\Bookmarking\Application\ProcessingSteps;
use App\Bookmarking\Read\StaleProcessing;
use Illuminate\Console\Command;

/**
 * Fails the Bookmarks stuck in a Processing step for longer than
 * booksmart.processing.stale_after_minutes (their job was lost with a worker
 * that died), so they free their Processing slot and the Member can Retry
 * them. Scheduled every fifteen minutes.
 */
class FailStaleProcessingCommand extends Command
{
    protected $signature = 'booksmart:fail-stale-processing';

    protected $description = 'Fail Bookmarks stuck in a Processing step, freeing their Processing slot';

    public function handle(StaleProcessing $stale, ProcessingSteps $steps): int
    {
        $since = now()->subMinutes(max(1, config()->integer('booksmart.processing.stale_after_minutes')));
        $failed = 0;

        foreach ($stale->unchangedSince($since) as $bookmark) {
            $steps->fail($bookmark['bookmarkId'], $bookmark['step'], "Processing stopped unexpectedly while {$bookmark['step']->value}. Retry it.");
            $failed++;
        }

        $this->info("Failed {$failed} stale Bookmark(s).");

        return self::SUCCESS;
    }
}
