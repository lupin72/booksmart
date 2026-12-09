import { router } from '@inertiajs/react';
import { cancel } from '@/actions/App/Http/Controllers/ImportController';
import { useProcessingPoll } from '@/components/processing-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export type ImportProgress = {
    id: string;
    source: string;
    fileName: string;
    status: 'running' | 'finished' | 'failed' | 'cancelled';
    total: number;
    processed: number;
    captured: number;
    alreadySaved: number;
    invalid: number;
    failureReason: string | null;
    startedAt: string;
};

const statusLabels: Record<ImportProgress['status'], string> = {
    running: 'Importing',
    finished: 'Imported',
    failed: 'Stopped',
    cancelled: 'Cancelled',
};

/**
 * The Workspace's latest Imports: progress while they run (refreshed every
 * few seconds, with the Bookmarks they Capture) with a way to cancel them,
 * then their summary.
 */
export function ImportProgressList({ imports }: { imports: ImportProgress[] }) {
    useProcessingPoll(
        imports.some((progress) => progress.status === 'running'),
        ['imports', 'bookmarks'],
    );

    if (imports.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-col gap-2 text-sm" aria-label="Imports">
            {imports.map((progress) => (
                <li
                    key={progress.id}
                    className="flex flex-col gap-1 rounded-md border p-3"
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant={
                                progress.status === 'failed'
                                    ? 'destructive'
                                    : progress.status === 'finished'
                                      ? 'secondary'
                                      : 'outline'
                            }
                        >
                            {statusLabels[progress.status]}
                        </Badge>
                        <span className="font-medium">{progress.fileName}</span>
                        <span className="text-muted-foreground">
                            {progress.source}
                        </span>
                        {progress.status === 'running' && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className="ml-auto"
                                onClick={() =>
                                    router.post(
                                        cancel.url(progress.id),
                                        {},
                                        {
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            >
                                Cancel Import
                            </Button>
                        )}
                    </div>
                    {progress.status === 'running' && (
                        <progress
                            className="h-2 w-full"
                            max={Math.max(progress.total, 1)}
                            value={progress.processed}
                            aria-label={`${progress.processed} of ${progress.total} entries`}
                        />
                    )}
                    <p className="text-muted-foreground">
                        {progress.processed} of {progress.total} entries:{' '}
                        {progress.captured} Captured, {progress.alreadySaved}{' '}
                        skipped (already saved), {progress.invalid} invalid.
                    </p>
                    {progress.failureReason !== null && (
                        <p className="text-destructive">
                            {progress.failureReason}
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}
