<?php

namespace App\Bookmarking;

use App\Bookmarking\Application\BroadcastProcessingChanges;
use App\Bookmarking\Console\FailStaleProcessingCommand;
use App\Bookmarking\Application\DeleteWorkspaceBookmarks;
use App\Bookmarking\Application\ImportFiles;
use App\Bookmarking\Application\LetWaitingBookmarksIn;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\ImportRepository;
use App\Bookmarking\Domain\ProcessingLine;
use App\Bookmarking\Infrastructure\DatabaseBookmarkRepository;
use App\Bookmarking\Infrastructure\DatabaseImportRepository;
use App\Bookmarking\Infrastructure\DatabaseProcessingLine;
use App\Bookmarking\Application\ReplayReadyBookmarks;
use App\Identity\Application\PluginEnabled;
use App\Identity\Application\WorkspaceDeleting;
use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Illuminate\Console\Scheduling\Schedule;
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
        ImportRepository::class => DatabaseImportRepository::class,
    ];

    public function boot(): void
    {
        // A Bookmark that leaves active Processing (or is deleted) frees a slot of its Workspace.
        Event::listen([BookmarkIndexed::class, BookmarkProcessingFailed::class, BookmarkDeleted::class], LetWaitingBookmarksIn::class);
        Event::listen(WorkspaceDeleting::class, DeleteWorkspaceBookmarks::class);
        Event::listen(WorkspaceDeleting::class, ImportFiles::class);
        Event::listen(PluginEnabled::class, ReplayReadyBookmarks::class);

        // Members watching the Workspace see every Processing state change live.
        Event::listen(BroadcastProcessingChanges::EVENTS, BroadcastProcessingChanges::class);

        if ($this->app->runningInConsole()) {
            $this->commands([FailStaleProcessingCommand::class]);
        }

        // A Bookmark whose step job was lost (e.g. with its worker) would hold its slot for good.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(FailStaleProcessingCommand::class)->everyFifteenMinutes();
        });
    }
}
