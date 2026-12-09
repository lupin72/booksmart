<?php

namespace App\Search;

use App\Bookmarking\Application\WaitingBookmarkLetIn;
use App\Search\Application\IndexBookmark;
use App\Search\Application\IndexNote;
use App\Search\Console\ReembedCommand;
use Booksmart\Contracts\Events\BookmarkEnriched;
use Booksmart\Contracts\Events\BookmarkNoteEdited;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Search bounded context: its Processing step (Indexing) and the
 * re-embed command.
 */
class SearchServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen([BookmarkEnriched::class, BookmarkProcessingResumed::class, WaitingBookmarkLetIn::class], IndexBookmark::class);
        Event::listen(BookmarkNoteEdited::class, IndexNote::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ReembedCommand::class]);
        }
    }
}
