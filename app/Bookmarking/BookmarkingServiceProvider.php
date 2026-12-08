<?php

namespace App\Bookmarking;

use App\Bookmarking\Application\LetWaitingBookmarksIn;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\ProcessingLine;
use App\Bookmarking\Infrastructure\DatabaseBookmarkRepository;
use App\Bookmarking\Infrastructure\DatabaseProcessingLine;
use Booksmart\Contracts\Events\BookmarkEnriched;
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
        Event::listen([BookmarkEnriched::class, BookmarkProcessingFailed::class], LetWaitingBookmarksIn::class);
    }
}
