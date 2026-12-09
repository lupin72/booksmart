<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\BookmarkChangedMeanwhile;
use Closure;

/**
 * Optimistic concurrency for the Bookmark aggregate: a change loads the
 * Bookmark, applies itself and saves; when the Bookmark was saved by someone
 * else in between, the whole change runs again on a fresh copy, so neither
 * a Processing step nor a Member ever overwrites the other's work.
 */
final class ConcurrentChanges
{
    private const int ATTEMPTS = 5;

    /**
     * @template T
     *
     * @param  Closure(): T  $change  loads, changes and saves the Bookmark
     *
     * @param-immediately-invoked-callable $change
     *
     * @return T
     *
     * @throws BookmarkChangedMeanwhile when the Bookmark kept changing on every attempt
     */
    public static function reapply(Closure $change): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $change();
            } catch (BookmarkChangedMeanwhile $e) {
                if ($attempt >= self::ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }
}
