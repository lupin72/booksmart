<?php

namespace App\Bookmarking\Application;

/**
 * What an Import did: new Bookmarks, entries the Workspace already had, and
 * entries refused (not an http(s) address).
 */
final readonly class ImportSummary
{
    public function __construct(
        public int $captured,
        public int $alreadySaved,
        public int $refused,
    ) {}
}
