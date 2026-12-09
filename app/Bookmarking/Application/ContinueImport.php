<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\Import;
use App\Bookmarking\Domain\ImportId;
use App\Bookmarking\Domain\ImportRepository;
use App\Bookmarking\Domain\ImportStoppedMeanwhile;
use App\Bookmarking\Domain\InvalidUrl;
use Booksmart\Contracts\Sources\SourceUnreadable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Captures the next batch of an Import's entries (at most
 * `booksmart.imports.batch_size`, for at most `batch_seconds`), then queues
 * itself again for the rest. Imports have their own queue, served after the
 * Processing steps; the Bookmarks they Capture wait in the Processing line
 * behind those Captured by hand.
 *
 * Progress is saved after every entry: a batch that runs again after a crash
 * starts after the last entry counted (an entry Captured but not yet
 * counted is then found by its Canonical URL and counted as already saved).
 * A batch running when the Import is cancelled stops at its next save.
 */
final class ContinueImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Seconds a batch may take: its time budget plus one slow Capture. */
    public int $timeout = 300;

    public function __construct(public readonly string $importId)
    {
        $this->onQueue(config()->string('booksmart.imports.queue'));
    }

    public function handle(ImportRepository $imports, BookmarkSources $sources, ImportFiles $files, CaptureBookmark $capture, ImportedContent $importedContent): void
    {
        try {
            $this->continue($imports, $sources, $files, $capture, $importedContent);
        } catch (ImportStoppedMeanwhile) {
            // Cancelled while this batch ran: the cancel already cleaned up.
        }
    }

    /**
     * @throws ImportStoppedMeanwhile
     */
    private function continue(ImportRepository $imports, BookmarkSources $sources, ImportFiles $files, CaptureBookmark $capture, ImportedContent $importedContent): void
    {
        $import = $imports->find(ImportId::fromString($this->importId));

        if ($import === null || ! $import->isRunning()) {
            return;
        }

        $source = $sources->availableIn($import->workspaceId)[$import->source] ?? null;

        if ($source === null) {
            $this->stop($import, 'The Plugin offering this Source was disabled, so the Import stopped.', $imports, $files);

            return;
        }

        $toSkip = $import->processed();
        $batchSize = max(1, config()->integer('booksmart.imports.batch_size'));
        $deadline = microtime(true) + config()->integer('booksmart.imports.batch_seconds');
        $done = 0;

        try {
            foreach ($source->entries($files->sourceFile($import)) as $entry) {
                if ($toSkip > 0) {
                    $toSkip--;

                    continue;
                }

                if ($done >= $batchSize || microtime(true) >= $deadline) {
                    self::dispatch($this->importId);

                    return;
                }

                try {
                    $providedContent = $entry->providedContent !== null && $importedContent->fits($entry->providedContent) ? $entry->providedContent : null;
                    $result = $capture->handle(
                        $import->workspaceId,
                        $entry->url,
                        $providedContent === null ? null : fn (BookmarkId $id) => $importedContent->keep($import->workspaceId->value, $id->value, $providedContent),
                        userTags: $entry->tags,
                        read: $entry->read,
                        importId: $import->id,
                    );
                    $result->alreadyCaptured ? $import->entryAlreadySaved() : $import->entryCaptured();
                } catch (InvalidUrl) {
                    $import->entryInvalid();
                }

                $imports->save($import);
                $done++;
            }
        } catch (SourceUnreadable $e) {
            $this->stop($import, $e->getMessage(), $imports, $files);

            return;
        }

        $import->finish();
        $imports->save($import);
        $files->forget($import);
    }

    /**
     * Retries did not help: stop the Import, keeping what it Captured.
     */
    public function failed(?Throwable $exception): void
    {
        $imports = app(ImportRepository::class);
        $import = $imports->find(ImportId::fromString($this->importId));

        if ($import !== null && $import->isRunning()) {
            try {
                $this->stop($import, 'Something went wrong while reading the file, so the Import stopped.', $imports, app(ImportFiles::class));
            } catch (ImportStoppedMeanwhile) {
                // Cancelled meanwhile.
            }
        }
    }

    /**
     * @throws ImportStoppedMeanwhile
     */
    private function stop(Import $import, string $reason, ImportRepository $imports, ImportFiles $files): void
    {
        $import->fail($reason);
        $imports->save($import);
        $files->forget($import);
    }
}
