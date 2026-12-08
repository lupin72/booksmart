<?php

namespace App\Bookmarking\Application;

use Closure;
use Illuminate\Support\Facades\Context;

/**
 * Which Bookmark and Processing step the current work is for, so that work
 * done along the way (e.g. Usage records of AI calls) can be attributed to it.
 *
 * Every ProcessingStepListener runs inside one. Work that is part of
 * Processing but not a step listener (e.g. indexing for Search after
 * BookmarkEnriched) wraps its AI calls in `run()` with its own step name.
 * Kept in Laravel's hidden Context, so jobs dispatched from inside inherit it.
 */
final class ProcessingScope
{
    private const string KEY = 'booksmart.processing';

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function run(string $workspaceId, string $bookmarkId, string $step, Closure $work): mixed
    {
        $previous = Context::getHidden(self::KEY);
        Context::addHidden(self::KEY, ['workspace_id' => $workspaceId, 'bookmark_id' => $bookmarkId, 'step' => $step]);

        try {
            return $work();
        } finally {
            $previous === null ? Context::forgetHidden(self::KEY) : Context::addHidden(self::KEY, $previous);
        }
    }

    /**
     * @return array{workspace_id: string, bookmark_id: string, step: string}|null
     */
    public static function current(): ?array
    {
        $scope = Context::getHidden(self::KEY);

        if (! is_array($scope) || ! is_string($scope['workspace_id'] ?? null) || ! is_string($scope['bookmark_id'] ?? null) || ! is_string($scope['step'] ?? null)) {
            return null;
        }

        return ['workspace_id' => $scope['workspace_id'], 'bookmark_id' => $scope['bookmark_id'], 'step' => $scope['step']];
    }
}
