<?php

namespace App\Bookmarking\Read;

/**
 * A Bookmark's Processing as shown to a Member.
 */
final readonly class ProcessingView
{
    public function __construct(
        public string $state,
        public ?string $failedStep,
        public ?string $failureReason,
    ) {}
}
