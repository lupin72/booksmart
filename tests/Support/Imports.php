<?php

namespace Tests\Support;

/**
 * Imports run in the background, one batch of entries per job on the
 * imports queue. Tests that keep jobs queued (`queue.default` = database)
 * run them here.
 */
final class Imports
{
    /**
     * Run the queued Import jobs: all of them, or only the next `$jobs`.
     */
    public static function run(?int $jobs = null): void
    {
        test()->artisan('queue:work', [
            '--queue' => config()->string('booksmart.imports.queue'),
            '--stop-when-empty' => true,
            '--sleep' => 0,
            '--memory' => 1024,
            ...($jobs === null ? [] : ['--max-jobs' => $jobs]),
        ])->assertSuccessful();
    }
}
