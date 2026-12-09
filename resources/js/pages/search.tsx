import { Form, Head, Link } from '@inertiajs/react';
import { BookmarkFilters, filterQuery } from '@/components/bookmark-filters';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { search } from '@/routes';
import { show } from '@/routes/bookmarks';
import type {
    BookmarkFilterChoices,
    BookmarkFilters as Filters,
    SearchResult,
} from '@/types';

export default function Search({
    query,
    results,
    filters,
    filterChoices,
}: {
    query: string;
    results: SearchResult[];
    filters: Filters;
    filterChoices: BookmarkFilterChoices;
}) {
    return (
        <>
            <Head title={query === '' ? 'Search' : `Search: ${query}`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Search"
                    description="Describe what you remember: Booksmart matches the meaning and the exact words."
                />

                <Form
                    {...search.form()}
                    className="flex flex-col gap-2 sm:flex-row sm:items-start"
                >
                    {({ processing }) => (
                        <>
                            {Object.entries(filterQuery(filters)).map(
                                ([name, value]) => (
                                    <input
                                        key={name}
                                        type="hidden"
                                        name={name}
                                        value={value}
                                    />
                                ),
                            )}
                            <div className="grid flex-1 gap-1">
                                <Label htmlFor="q" className="sr-only">
                                    Search
                                </Label>
                                <Input
                                    id="q"
                                    name="q"
                                    type="search"
                                    defaultValue={query}
                                    placeholder="That article about making pages lighter…"
                                    autoComplete="off"
                                    required
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={processing}
                                data-test="search-button"
                            >
                                Search
                            </Button>
                        </>
                    )}
                </Form>

                {query !== '' && (
                    <BookmarkFilters
                        filters={filters}
                        choices={filterChoices}
                        url={(filterParams) =>
                            search.url({
                                query: { q: query, ...filterParams },
                            })
                        }
                    />
                )}

                {query !== '' && results.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Nothing found for “{query}”.
                    </p>
                )}

                {results.length > 0 && (
                    <ul className="divide-y rounded-xl border">
                        {results.map((result) => (
                            <li key={result.bookmarkId}>
                                <Link
                                    href={show(result.bookmarkId)}
                                    className="block space-y-1 p-4 hover:bg-accent/50"
                                >
                                    <span className="block truncate font-medium">
                                        {result.title ?? result.url}
                                    </span>
                                    <span className="block truncate text-sm text-muted-foreground">
                                        {result.url}
                                    </span>
                                    {(result.chunk ?? result.summary) && (
                                        <p className="line-clamp-3 text-sm">
                                            {result.chunk ?? result.summary}
                                        </p>
                                    )}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

Search.layout = {
    breadcrumbs: [
        {
            title: 'Search',
            href: search(),
        },
    ],
};
