import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/bookmarks';
import type {
    BookmarkFilterChoices,
    BookmarkFilters as Filters,
} from '@/types';

const selectClassName =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

const typeNames: Record<string, string> = {
    article: 'Articles',
    video: 'Videos',
    pdf: 'PDFs',
    post: 'Posts',
};

const stateNames: Record<string, string> = {
    pending: 'Pending',
    extracting: 'Extracting',
    enriching: 'Enriching',
    indexing: 'Indexing',
    ready: 'Ready',
    failed: 'Failed',
};

/**
 * The query string parameters of the filters that are set.
 */
export function filterQuery(filters: Filters): Record<string, string> {
    const query: Record<string, string> = {};

    if (filters.tag) query.tag = filters.tag;
    if (filters.type) query.type = filters.type;
    if (filters.favourite) query.favourite = '1';
    if (filters.read) query.read = filters.read;
    if (filters.state) query.state = filters.state;

    return query;
}

/**
 * Narrows the Bookmark list (or Search results) by tag, Content Type,
 * favourite, read state and Processing state. All chosen filters apply
 * together; they live in the address so a filtered list can be bookmarked.
 */
export function BookmarkFilters({
    filters,
    choices,
    url = (query) => index.url({ query }),
}: {
    filters: Filters;
    choices: BookmarkFilterChoices;
    url?: (query: Record<string, string>) => string;
}) {
    const apply = (changes: Partial<Filters>) => {
        router.get(
            url(filterQuery({ ...filters, ...changes })),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    };

    const active =
        filters.tag !== null ||
        filters.type !== null ||
        filters.favourite ||
        filters.read !== null ||
        filters.state !== null;

    return (
        <div
            role="search"
            aria-label="Filter Bookmarks"
            className="flex flex-wrap items-end gap-3"
        >
            <div className="grid gap-1">
                <Label htmlFor="filter-tag">Tag</Label>
                <select
                    id="filter-tag"
                    name="filter-tag"
                    className={selectClassName}
                    value={filters.tag ?? ''}
                    onChange={(e) => apply({ tag: e.target.value || null })}
                >
                    <option value="">Any tag</option>
                    {choices.tags.map((tag) => (
                        <option key={tag} value={tag}>
                            {tag}
                        </option>
                    ))}
                </select>
            </div>

            <div className="grid gap-1">
                <Label htmlFor="filter-type">Type</Label>
                <select
                    id="filter-type"
                    name="filter-type"
                    className={selectClassName}
                    value={filters.type ?? ''}
                    onChange={(e) => apply({ type: e.target.value || null })}
                >
                    <option value="">Any type</option>
                    {choices.types.map((type) => (
                        <option key={type} value={type}>
                            {typeNames[type] ?? type}
                        </option>
                    ))}
                </select>
            </div>

            <div className="grid gap-1">
                <Label htmlFor="filter-read">Read</Label>
                <select
                    id="filter-read"
                    name="filter-read"
                    className={selectClassName}
                    value={filters.read ?? ''}
                    onChange={(e) =>
                        apply({
                            read:
                                e.target.value === 'read' ||
                                e.target.value === 'unread'
                                    ? e.target.value
                                    : null,
                        })
                    }
                >
                    <option value="">Read or unread</option>
                    <option value="unread">Unread</option>
                    <option value="read">Read</option>
                </select>
            </div>

            <div className="grid gap-1">
                <Label htmlFor="filter-state">State</Label>
                <select
                    id="filter-state"
                    name="filter-state"
                    className={selectClassName}
                    value={filters.state ?? ''}
                    onChange={(e) =>
                        apply({
                            state:
                                choices.states.find(
                                    (state) => state === e.target.value,
                                ) ?? null,
                        })
                    }
                >
                    <option value="">Any state</option>
                    {choices.states.map((state) => (
                        <option key={state} value={state}>
                            {stateNames[state] ?? state}
                        </option>
                    ))}
                </select>
            </div>

            <label className="flex h-9 items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    name="filter-favourite"
                    checked={filters.favourite}
                    onChange={(e) => apply({ favourite: e.target.checked })}
                />
                Favourites only
            </label>

            {active && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() =>
                        apply({
                            tag: null,
                            type: null,
                            favourite: false,
                            read: null,
                            state: null,
                        })
                    }
                >
                    Clear filters
                </Button>
            )}
        </div>
    );
}
