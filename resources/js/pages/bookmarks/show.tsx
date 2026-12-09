import { Head, router } from '@inertiajs/react';
import { BookmarkMarks } from '@/components/bookmark-marks';
import { BookmarkNote } from '@/components/bookmark-note';
import { BookmarkTags } from '@/components/bookmark-tags';
import { DeleteBookmark } from '@/components/delete-bookmark';
import { FlaggedBadge, FlaggedNotice } from '@/components/flagged-badge';
import Heading from '@/components/heading';
import { isProcessing, ProcessingBadge } from '@/components/processing-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useProcessingUpdates } from '@/hooks/use-processing-updates';
import {
    index,
    original as originalFile,
    reprocess,
    retry,
} from '@/routes/bookmarks';
import type { BookmarkDetail, Digest, OriginalFile } from '@/types';

export default function BookmarkShow({
    bookmark,
    content,
    digest,
    original,
    status,
}: {
    bookmark: BookmarkDetail;
    content: string | null;
    digest: Digest | null;
    original: OriginalFile | null;
    status: string | null;
}) {
    useProcessingUpdates(
        isProcessing(bookmark.processing),
        ['bookmark', 'content', 'digest', 'original'],
        bookmark.id,
    );

    const canReprocess = !isProcessing(bookmark.processing);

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
                {status === 'captured' && (
                    <Alert>
                        <AlertTitle>Saved to Booksmart</AlertTitle>
                        <AlertDescription>
                            Booksmart is reading this page in the background.
                        </AlertDescription>
                    </Alert>
                )}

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
                    <div className="flex flex-wrap items-center gap-4">
                        <BookmarkMarks
                            bookmarkId={bookmark.id}
                            favourite={bookmark.favourite}
                            read={bookmark.read}
                        />
                        <a
                            href={bookmark.url}
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                            className="text-sm underline underline-offset-4"
                        >
                            Open the original
                        </a>
                        {original && (
                            <a
                                href={originalFile.url(bookmark.id)}
                                download={original.filename}
                                className="text-sm underline underline-offset-4"
                            >
                                Download PDF ({describeFile(original)})
                            </a>
                        )}
                        {canReprocess && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    router.post(reprocess.url(bookmark.id))
                                }
                            >
                                Reprocess
                            </Button>
                        )}
                        <DeleteBookmark bookmarkId={bookmark.id} />
                    </div>
                </div>

                {bookmark.processing.state === 'failed' && (
                    <Alert variant="destructive">
                        <AlertTitle>
                            Failed while {bookmark.processing.failedStep}
                        </AlertTitle>
                        <AlertDescription>
                            <p>{bookmark.processing.failureReason}</p>
                            <Button
                                variant="outline"
                                size="sm"
                                className="mt-2"
                                onClick={() =>
                                    router.post(retry.url(bookmark.id))
                                }
                            >
                                Retry {bookmark.processing.failedStep}
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                {digest?.outOfDate && (
                    <Alert data-test="digest-out-of-date">
                        <AlertTitle>Written with an older Template</AlertTitle>
                        <AlertDescription>
                            <p>
                                This Digest comes from version{' '}
                                {digest.templateVersion} of the Template; the
                                current version is{' '}
                                {digest.currentTemplateVersion}.
                            </p>
                            {canReprocess && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="mt-2"
                                    onClick={() =>
                                        router.post(reprocess.url(bookmark.id))
                                    }
                                >
                                    Reprocess with new Template
                                </Button>
                            )}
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
                        {digest.customFields.length > 0 && (
                            <dl className="space-y-3" data-test="custom-fields">
                                {digest.customFields.map((field) => (
                                    <div key={field.name} className="space-y-1">
                                        <dt className="text-sm font-medium">
                                            {field.name}
                                        </dt>
                                        <dd className="text-sm text-muted-foreground">
                                            {field.type === 'list' ? (
                                                <ul className="list-disc space-y-1 pl-5">
                                                    {field.value.map((item) => (
                                                        <li key={item}>
                                                            {item}
                                                        </li>
                                                    ))}
                                                </ul>
                                            ) : (
                                                field.value || '—'
                                            )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </section>
                )}

                <BookmarkTags
                    bookmarkId={bookmark.id}
                    tags={bookmark.tags}
                    userTags={bookmark.userTags}
                />

                <BookmarkNote bookmarkId={bookmark.id} note={bookmark.note} />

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

function describeFile(file: OriginalFile): string {
    const size =
        file.sizeBytes >= 1024 * 1024
            ? `${(file.sizeBytes / (1024 * 1024)).toFixed(1)} MB`
            : `${Math.max(1, Math.round(file.sizeBytes / 1024))} KB`;

    return file.pageCount === null
        ? size
        : `${file.pageCount} ${file.pageCount === 1 ? 'page' : 'pages'}, ${size}`;
}

BookmarkShow.layout = {
    breadcrumbs: [
        {
            title: 'Bookmarks',
            href: index(),
        },
    ],
};
