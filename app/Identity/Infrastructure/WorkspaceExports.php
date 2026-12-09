<?php

namespace App\Identity\Infrastructure;

use App\Identity\Domain\Role;
use DateTimeImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The Workspace exports Owners asked for: one row each in
 * `workspace_exports` and, once built, a zip archive on
 * booksmart.exports.disk under the Workspace's directory.
 */
final readonly class WorkspaceExports
{
    public function __construct(
        private ConnectionInterface $db,
        private Filesystems $filesystems,
        private Config $config,
    ) {}

    /**
     * Record a new export of the Workspace, asked for by the user; returns its id.
     */
    public function start(string $workspaceId, int $userId): string
    {
        $id = Str::uuid7()->toString();

        $this->db->table('workspace_exports')->insert([
            'id' => $id,
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'disk' => $this->config->string('booksmart.exports.disk'),
            'path' => "workspaces/{$workspaceId}/exports/{$id}.zip",
            'created_at' => now(),
        ]);

        return $id;
    }

    public function find(string $exportId): ?WorkspaceExport
    {
        if (! Str::isUuid($exportId)) {
            return null;
        }

        return self::toExport($this->db->table('workspace_exports')->where('id', $exportId)->first());
    }

    /**
     * The completed export, when the user is an Owner of its Workspace;
     * null for anyone else (the link must not reveal it exists).
     */
    public function downloadableBy(string $exportId, int $userId): ?WorkspaceExport
    {
        if (! Str::isUuid($exportId)) {
            return null;
        }

        return self::toExport($this->db->table('workspace_exports')
            ->join('workspace_members', fn (JoinClause $join) => $join
                ->on('workspace_members.workspace_id', '=', 'workspace_exports.workspace_id')
                ->where('workspace_members.user_id', $userId)
                ->where('workspace_members.role', Role::Owner->value))
            ->where('workspace_exports.id', $exportId)
            ->whereNotNull('workspace_exports.completed_at')
            ->first(['workspace_exports.*']));
    }

    /**
     * Store the built archive (a local file) and mark the export complete.
     */
    public function complete(WorkspaceExport $export, string $archive): void
    {
        $stream = fopen($archive, 'rb');

        if ($stream === false) {
            throw new RuntimeException("The export archive [{$archive}] cannot be read.");
        }

        try {
            $this->filesystems->disk($export->disk)->writeStream($export->path, $stream);
        } finally {
            fclose($stream);
        }

        $this->db->table('workspace_exports')->where('id', $export->id)->update(['completed_at' => now()]);
    }

    public function disk(WorkspaceExport $export): Filesystem
    {
        return $this->filesystems->disk($export->disk);
    }

    /**
     * Forget an export that could not be built.
     */
    public function discard(string $exportId): void
    {
        $export = $this->find($exportId);

        if ($export !== null) {
            $this->filesystems->disk($export->disk)->delete($export->path);
            $this->db->table('workspace_exports')->where('id', $exportId)->delete();
        }
    }

    /**
     * Delete the archives whose download link has expired (and exports that
     * were never built); returns how many went.
     */
    public function prune(DateTimeImmutable $now): int
    {
        $linkExpiry = $now->modify('-'.$this->config->integer('booksmart.exports.link_ttl_minutes').' minutes');

        $expired = $this->db->table('workspace_exports')
            ->where(fn (Builder $query) => $query
                ->where('completed_at', '<=', $linkExpiry)
                ->orWhere(fn (Builder $query) => $query->whereNull('completed_at')->where('created_at', '<=', $now->modify('-1 day'))))
            ->get(['id']);

        foreach ($expired as $export) {
            /** @var object{id: string} $export */
            $this->discard($export->id);
        }

        return $expired->count();
    }

    private static function toExport(?object $row): ?WorkspaceExport
    {
        if ($row === null) {
            return null;
        }

        /** @var object{id: string, workspace_id: string, user_id: int, disk: string, path: string, completed_at: ?string} $row */
        return new WorkspaceExport(
            id: $row->id,
            workspaceId: $row->workspace_id,
            userId: (int) $row->user_id,
            disk: $row->disk,
            path: $row->path,
            completed: $row->completed_at !== null,
        );
    }

    /**
     * Delete every export archive of the Workspace (Workspace deletion).
     */
    public function forgetWorkspace(string $workspaceId): void
    {
        /** @var list<string> $disks */
        $disks = $this->db->table('workspace_exports')->where('workspace_id', $workspaceId)->distinct()->pluck('disk')->all();

        foreach (array_unique([...$disks, $this->config->string('booksmart.exports.disk')]) as $disk) {
            $this->filesystems->disk($disk)->deleteDirectory("workspaces/{$workspaceId}/exports");
        }

        $this->db->table('workspace_exports')->where('workspace_id', $workspaceId)->delete();
    }
}
