<?php

namespace App\Identity\Application;

use App\Bookmarking\Read\BookmarkDetails;
use App\Enrichment\Read\Digests;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\WorkspaceExportReadyNotification;
use App\Identity\Infrastructure\WorkspaceExports;
use App\Ingestion\Read\Contents;
use App\Ingestion\Read\Originals;
use App\Models\User;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds a Workspace export in the background: a zip archive with
 * `workspace.json`, one `bookmarks/{id}.json` per Bookmark (metadata,
 * Processing state, tags, favourite and read marks, Note, Digest, Content)
 * and the stored originals under `originals/{id}/`. Then emails the Owner who asked for it a time-limited
 * download link. Each context's read model supplies its part (ADR-0005).
 */
final class ExportWorkspace implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public readonly string $exportId) {}

    public function handle(
        WorkspaceExports $exports,
        WorkspaceRepository $workspaces,
        BookmarkDetails $bookmarks,
        Digests $digests,
        Contents $contents,
        Originals $originals,
        Filesystems $filesystems,
        Config $config,
    ): void {
        $export = $exports->find($this->exportId);

        if ($export === null) {
            return; // the Workspace was deleted meanwhile
        }

        $workspaceId = WorkspaceId::fromString($export->workspace_id);
        $workspace = $workspaces->find($workspaceId);
        $owner = User::query()->find($export->user_id);

        if ($workspace === null || $owner === null) {
            return;
        }

        $archive = (string) tempnam(sys_get_temp_dir(), 'booksmart-export-');
        $zip = new ZipArchive;

        try {
            if ($zip->open($archive, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The export archive could not be created.');
            }

            $count = 0;

            foreach ($bookmarks->allIn($workspaceId) as $bookmark) {
                $original = $originals->find($workspaceId, $bookmark->id);
                $originalPath = null;

                if ($original !== null) {
                    $originalPath = "originals/{$bookmark->id}/".basename($original->filename);
                    $zip->addFromString($originalPath, (string) $filesystems->disk($original->disk)->get($original->path));
                }

                $zip->addFromString("bookmarks/{$bookmark->id}.json", self::json([
                    ...get_object_vars($bookmark),
                    'digest' => $digests->find($workspaceId, $bookmark->id),
                    'content' => $contents->find($workspaceId, $bookmark->id),
                    'original' => $original === null ? null : [...$original->jsonSerialize(), 'path' => $originalPath],
                ]));

                $count++;
            }

            $zip->addFromString('workspace.json', self::json([
                'name' => $workspace->name(),
                'exportedAt' => now()->toIso8601String(),
                'bookmarks' => $count,
            ]));

            $zip->close();

            $exports->complete($export, $archive);
        } finally {
            @unlink($archive);
        }

        $ttl = $config->integer('booksmart.exports.link_ttl_minutes');

        $owner->notify(new WorkspaceExportReadyNotification(
            workspaceName: $workspace->name(),
            downloadUrl: URL::temporarySignedRoute('workspace-exports.download', now()->addMinutes($ttl), ['export' => $export->id]),
            validForMinutes: $ttl,
        ));
    }

    public function failed(?Throwable $exception): void
    {
        app(WorkspaceExports::class)->discard($this->exportId);
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
