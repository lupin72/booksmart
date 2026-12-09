<?php

namespace App\Bookmarking\Read;

/**
 * An Import as shown to Members: how far it got and, once it ended, its
 * summary (Captured, already saved, invalid).
 */
final readonly class ImportProgress
{
    /**
     * @param  'running'|'finished'|'failed'|'cancelled'  $status
     */
    public function __construct(
        public string $id,
        public string $source,
        public string $fileName,
        public string $status,
        public int $total,
        public int $processed,
        public int $captured,
        public int $alreadySaved,
        public int $invalid,
        public ?string $failureReason,
        public string $startedAt,
    ) {}
}
