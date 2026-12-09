import { Head } from '@inertiajs/react';
import { FlaggedBadge, FlaggedNotice } from '@/components/flagged-badge';
import Heading from '@/components/heading';
import {
    isProcessing,
    ProcessingBadge,
    useProcessingPoll,
} from '@/components/processing-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { index } from '@/routes/bookmarks';
import type { BookmarkDetail, Digest } from '@/types';

export default function BookmarkShow({
    bookmark,
    content,
    digest,
    status,
}: {
    bookmark: BookmarkDetail;
    content: string | null;
    digest: Digest | null;
    status: string | null;
}) {
    useProcessingPoll(isProcessing(bookmark.processing), [
        'bookmark',
        'content',
        'digest',
    ]);

    const details = [
        bookmark.author,
        bookmark.publishedAt,
        digest && `${digest.estimatedMinutes} min`,
        digest?.contentType ?? bookmark.contentType,
    ].filter(Boolean);

    return (
        <>
            <Head title={bookmark.title ?? 'Bookmark'} />

            <div className="flex h-full max-w-3xl flex-1 flex-col gap-6 p-4">
                {status === 'already-captured' && (
                    <Alert>
                        <AlertTitle>Already captured</AlertTitle>
                        <AlertDescription>
                            This page is already a Bookmark in this Workspace.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="space-y-2">
                    <div className="flex items-center gap-2">
                        <ProcessingBadge processing={bookmark.processing} />
                        {bookmark.flagReason && (
                            <FlaggedBadge reason={bookmark.flagReason} />
                        )}
                        {details.length > 0 && (
                            <span className="text-sm text-muted-foreground">
                                {details.join(' · ')}
                            </span>
                        )}
                    </div>
                    <Heading
                        title={bookmark.title ?? bookmark.url}
                        description={bookmark.url}
                    />
                    <a
                        href={bookmark.url}
                        target="_blank"
                        rel="noopener noreferrer nofollow"
                        className="text-sm underline underline-offset-4"
                    >
                        Open the original
                    </a>
                </div>

                {bookmark.processing.state === 'failed' && (
                    <Alert variant="destructive">
                        <AlertTitle>
                            Failed while {bookmark.processing.failedStep}
                        </AlertTitle>
                        <AlertDescription>
                            {bookmark.processing.failureReason}
                        </AlertDescription>
                    </Alert>
                )}

                {bookmark.flagReason && (
                    <FlaggedNotice reason={bookmark.flagReason} />
                )}

                {digest && (
                    <section className="space-y-3">
                        <h2 className="font-medium">Digest</h2>
                        <p>{digest.summary}</p>
                        <ul className="list-disc space-y-1 pl-5">
                            {digest.keyPoints.map((point) => (
                                <li key={point}>{point}</li>
                            ))}
                        </ul>
                    </section>
                )}

                {bookmark.tags.length > 0 && (
                    <div className="flex flex-wrap gap-1">
                        {bookmark.tags.map((tag) => (
                            <Badge key={tag} variant="outline">
                                {tag}
                            </Badge>
                        ))}
                    </div>
                )}

                {content && (
                    <section className="space-y-3">
                        <h2 className="font-medium">Content</h2>
                        <div className="text-sm leading-relaxed whitespace-pre-line text-muted-foreground">
                            {content}
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

BookmarkShow.layout = {
    breadcrumbs: [
        {
            title: 'Bookmarks',
            href: index(),
        },
    ],
};
