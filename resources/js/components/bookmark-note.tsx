import { Form, router } from '@inertiajs/react';
import BookmarkNoteController from '@/actions/App/Http/Controllers/BookmarkNoteController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

const NOTE_MAX_LENGTH = 20000;

/**
 * The Member's personal Note on a Bookmark: add, edit or clear it.
 */
export function BookmarkNote({
    bookmarkId,
    note,
}: {
    bookmarkId: string;
    note: string | null;
}) {
    const options = { preserveScroll: true };

    return (
        <section className="space-y-3" aria-label="Note">
            <h2 className="font-medium">
                <Label htmlFor="note">Note</Label>
            </h2>

            <Form
                {...BookmarkNoteController.form(bookmarkId)}
                options={options}
                className="space-y-2"
            >
                {({ processing, errors }) => (
                    <>
                        <textarea
                            // Remount with the saved Note after each change.
                            key={note ?? ''}
                            id="note"
                            name="note"
                            defaultValue={note ?? ''}
                            maxLength={NOTE_MAX_LENGTH}
                            placeholder="Your thoughts about this Bookmark"
                            className="min-h-28 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                        />
                        <InputError message={errors.note} />
                        <div className="flex gap-2">
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                disabled={processing}
                            >
                                Save note
                            </Button>
                            {note !== null && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    disabled={processing}
                                    onClick={() =>
                                        router.put(
                                            BookmarkNoteController.url(
                                                bookmarkId,
                                            ),
                                            { note: '' },
                                            options,
                                        )
                                    }
                                >
                                    Clear note
                                </Button>
                            )}
                        </div>
                    </>
                )}
            </Form>
        </section>
    );
}
