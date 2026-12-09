import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { destroy } from '@/routes/bookmarks';

/**
 * Hard delete of a Bookmark, after confirmation: its Content, Digest, tags,
 * Chunks and stored files are removed for good.
 */
export function DeleteBookmark({ bookmarkId }: { bookmarkId: string }) {
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    size="sm"
                    data-test="delete-bookmark-button"
                >
                    Delete
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Delete this Bookmark?</DialogTitle>
                <DialogDescription>
                    Its Content, Digest, tags, Search index and any stored file
                    are deleted for good. This cannot be undone.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        disabled={processing}
                        data-test="confirm-delete-bookmark-button"
                        onClick={() =>
                            router.delete(destroy.url(bookmarkId), {
                                onStart: () => setProcessing(true),
                                onFinish: () => setProcessing(false),
                            })
                        }
                    >
                        Delete Bookmark
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
