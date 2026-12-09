import { Form, Head, Link, usePage } from '@inertiajs/react';
import BookmarkController from '@/actions/App/Http/Controllers/BookmarkController';
import { BookmarkFilters } from '@/components/bookmark-filters';
import { BookmarkMarks } from '@/components/bookmark-marks';
import { FlaggedBadge } from '@/components/flagged-badge';
import Heading from '@/components/heading';
import { ImportForm } from '@/components/import-form';
import type { ImportSource } from '@/components/import-form';
import { ImportProgressList } from '@/components/import-progress';
import type { ImportProgress } from '@/components/import-progress';
import InputError from '@/components/input-error';
import { isProcessing, ProcessingBadge } from '@/components/processing-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useProcessingUpdates } from '@/hooks/use-processing-updates';
import { index, show } from '@/routes/bookmarks';
import type {
    BookmarkFilterChoices,
    BookmarkFilters as Filters,
    BookmarkListItem,
} from '@/types';

export default function BookmarksIndex({
    bookmarks,
    filters,
    filterChoices,
    importSources,
    imports,
}: {
    bookmarks: BookmarkListItem[];
    filters: Filters;
    filterChoices: BookmarkFilterChoices;
    importSources: ImportSource[];
    imports: ImportProgress[];
}) {
    // A Quick Capture (bookmarklet, share sheet) without a web address lands here with its error.
    const quickCaptureError = usePage().props.errors.url;

    const filtered =
        filters.tag !== null ||
        filters.type !== null ||
        filters.favourite ||
        filters.read !== null ||
        filters.state !== null;

    useProcessingUpdates(
        bookmarks.some((bookmark) => isProcessing(bookmark.processing)),
        ['bookmarks'],
    );

    return (
        <>
            <Head title="Bookmarks" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Bookmarks"
                    description="Paste a link: Booksmart reads, summarises and tags it in the background."
                />

                <Form
                    {...BookmarkController.store.form()}
                    resetOnSuccess
                    className="flex flex-col gap-2 sm:flex-row sm:items-start"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid flex-1 gap-1">
                                <Label htmlFor="url" className="sr-only">
                                    Web address
                                </Label>
                                <Input
                                    id="url"
                                    name="url"
                                    type="text"
                                    inputMode="url"
                                    placeholder="https://…"
                                    autoComplete="off"
                                    required
                                />
                                <InputError
                                    message={errors.url ?? quickCaptureError}
                                />
                            </div>
                            <Button type="submit" disabled={processing}>
                                Capture
                            </Button>
                        </>
                    )}
                </Form>

                <ImportForm sources={importSources} />
                <ImportProgressList imports={imports} />

                <BookmarkFilters filters={filters} choices={filterChoices} />

                {bookmarks.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {filtered
                            ? 'No Bookmarks match these filters.'
                            : 'No Bookmarks yet.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {bookmarks.map((bookmark) => (
                            <li
                                key={bookmark.id}
                                className="flex items-start hover:bg-accent/50"
                                data-bookmark={bookmark.id}
                            >
                                <Link
                                    href={show(bookmark.id)}
                                    className="flex min-w-0 flex-1 items-start gap-4 p-4"
                                >
                                    {bookmark.imageUrl && (
                                        <img
                                            src={bookmark.imageUrl}
                                            alt=""
                                            loading="lazy"
                                            referrerPolicy="no-referrer"
                                            className="hidden size-16 shrink-0 rounded-md object-cover sm:block"
                                        />
                                    )}
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex items-center gap-2">
                                            <span className="truncate font-medium">
                                                {bookmark.title ?? bookmark.url}
                                            </span>
                                            <ProcessingBadge
                                                processing={bookmark.processing}
                                            />
                                            {bookmark.flagReason && (
                                                <FlaggedBadge
                                                    reason={bookmark.flagReason}
                                                />
                                            )}
                                        </div>
                                        <p className="truncate text-sm text-muted-foreground">
                                            {bookmark.url}
                                        </p>
                                        {bookmark.processing.state ===
                                            'failed' && (
                                            <p className="text-sm text-destructive">
                                                {
                                                    bookmark.processing
                                                        .failureReason
                                                }
                                            </p>
                                        )}
                                        {bookmark.flagReason && (
                                            <p className="text-sm text-amber-700 dark:text-amber-400">
                                                {bookmark.flagReason}
                                            </p>
                                        )}
                                        {bookmark.tags.length > 0 && (
                                            <div className="flex flex-wrap gap-1">
                                                {bookmark.tags.map((tag) => (
                                                    <Badge
                                                        key={tag}
                                                        variant="outline"
                                                    >
                                                        {tag}
                                                    </Badge>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                </Link>
                                <div className="p-3">
                                    <BookmarkMarks
                                        bookmarkId={bookmark.id}
                                        favourite={bookmark.favourite}
                                        read={bookmark.read}
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

BookmarksIndex.layout = {
    breadcrumbs: [
        {
            title: 'Bookmarks',
            href: index(),
        },
    ],
};
