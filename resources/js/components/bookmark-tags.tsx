import { Form, router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import BookmarkTagController from '@/actions/App/Http/Controllers/BookmarkTagController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * A Bookmark's tags, editable by the Member: confirm a Suggested Tag, remove
 * any tag, or add a new one. Added and confirmed tags become User Tags.
 */
export function BookmarkTags({
    bookmarkId,
    tags,
    userTags,
}: {
    bookmarkId: string;
    tags: string[];
    userTags: string[];
}) {
    const options = { preserveScroll: true };

    const confirm = (tag: string) =>
        router.post(
            BookmarkTagController.store.url(bookmarkId),
            { tag },
            options,
        );

    const remove = (tag: string) =>
        router.delete(
            BookmarkTagController.destroy.url([bookmarkId, tag]),
            options,
        );

    return (
        <section className="space-y-3" aria-label="Tags">
            <h2 className="font-medium">Tags</h2>

            {tags.length > 0 ? (
                <ul className="flex flex-wrap gap-1">
                    {tags.map((tag) => {
                        const isUserTag = userTags.includes(tag);

                        return (
                            <li key={tag}>
                                <Badge
                                    variant={
                                        isUserTag ? 'secondary' : 'outline'
                                    }
                                    className="gap-1 pr-1"
                                    title={
                                        isUserTag ? 'Your tag' : 'Suggested tag'
                                    }
                                >
                                    {tag}
                                    {!isUserTag && (
                                        <button
                                            type="button"
                                            onClick={() => confirm(tag)}
                                            aria-label={`Confirm tag ${tag}`}
                                            className="rounded-sm hover:bg-accent"
                                        >
                                            <Check className="size-3" />
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => remove(tag)}
                                        aria-label={`Remove tag ${tag}`}
                                        className="rounded-sm hover:bg-accent"
                                    >
                                        <X className="size-3" />
                                    </button>
                                </Badge>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">No tags yet.</p>
            )}

            <Form
                {...BookmarkTagController.store.form(bookmarkId)}
                options={options}
                resetOnSuccess
                className="flex flex-col gap-2 sm:flex-row sm:items-start"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid flex-1 gap-1">
                            <Label htmlFor="tag" className="sr-only">
                                New tag
                            </Label>
                            <Input
                                id="tag"
                                name="tag"
                                placeholder="Add a tag"
                                autoComplete="off"
                                maxLength={64}
                                required
                            />
                            <InputError message={errors.tag} />
                        </div>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={processing}
                        >
                            Add tag
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}
