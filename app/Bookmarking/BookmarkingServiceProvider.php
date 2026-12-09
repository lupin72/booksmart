<?php

namespace App\Bookmarking;

use App\Bookmarking\Application\BroadcastProcessingChanges;
use App\Bookmarking\Application\LetWaitingBookmarksIn;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\ProcessingLine;
use App\Bookmarking\Infrastructure\DatabaseBookmarkRepository;
use App\Bookmarking\Infrastructure\DatabaseProcessingLine;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Bookmarking bounded context.
 */
class BookmarkingServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        BookmarkRepository::class => DatabaseBookmarkRepository::class,
        ProcessingLine::class => DatabaseProcessingLine::class,
    ];

    public function boot(): void
    {
        // A Bookmark that leaves active Processing frees a slot of its Workspace.
        Event::listen([BookmarkIndexed::class, BookmarkProcessingFailed::class], LetWaitingBookmarksIn::class);

        // Members watching the Workspace see every Processing state change live.
        Event::listen(BroadcastProcessingChanges::EVENTS, BroadcastProcessingChanges::class);
    }
}
