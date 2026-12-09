import { router } from '@inertiajs/react';
import { BookOpenCheck, Star } from 'lucide-react';
import BookmarkMarkController from '@/actions/App/Http/Controllers/BookmarkMarkController';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const options = { preserveScroll: true, preserveState: true };

/**
 * Favourite and read/unread toggles of one Bookmark, used on the list and
 * on the detail page.
 */
export function BookmarkMarks({
    bookmarkId,
    favourite,
    read,
}: {
    bookmarkId: string;
    favourite: boolean;
    read: boolean;
}) {
    const toggleFavourite = () =>
        favourite
            ? router.delete(
                  BookmarkMarkController.unfavourite.url(bookmarkId),
                  options,
              )
            : router.put(
                  BookmarkMarkController.favourite.url(bookmarkId),
                  {},
                  options,
              );

    const toggleRead = () =>
        read
            ? router.delete(
                  BookmarkMarkController.unread.url(bookmarkId),
                  options,
              )
            : router.put(
                  BookmarkMarkController.read.url(bookmarkId),
                  {},
                  options,
              );

    return (
        <div className="flex items-center gap-1">
            <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={toggleFavourite}
                aria-pressed={favourite}
                aria-label={
                    favourite ? 'Remove from favourites' : 'Mark as favourite'
                }
                title={favourite ? 'Favourite' : 'Not a favourite'}
            >
                <Star
                    className={cn(
                        'size-4',
                        favourite && 'fill-yellow-400 text-yellow-500',
                    )}
                />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={toggleRead}
                aria-pressed={read}
                aria-label={read ? 'Mark as unread' : 'Mark as read'}
                title={read ? 'Read' : 'Unread'}
            >
                <BookOpenCheck
                    className={cn(
                        'size-4',
                        read ? 'text-primary' : 'text-muted-foreground/50',
                    )}
                />
            </Button>
        </div>
    );
}
