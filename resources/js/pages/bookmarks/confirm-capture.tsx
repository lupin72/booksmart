import { Form, Head, Link } from '@inertiajs/react';
import BookmarkController from '@/actions/App/Http/Controllers/BookmarkController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { index as bookmarksIndex } from '@/routes/bookmarks';

type Props = {
    url: string;
    workspace: string | null;
};

/**
 * A link from another site opened Quick Capture: nothing is saved until the
 * Member confirms.
 */
export default function ConfirmCapture({ url, workspace }: Props) {
    return (
        <>
            <Head title="Save this page?" />

            <div className="mx-auto w-full max-w-lg space-y-6 p-6">
                <Heading
                    title="Save this page?"
                    description={
                        workspace
                            ? `It will be saved to the Workspace "${workspace}".`
                            : 'It will be saved to your current Workspace.'
                    }
                />

                <p className="rounded-md border p-4 font-mono text-sm break-all">
                    {url}
                </p>

                <div className="flex gap-2">
                    <Form {...BookmarkController.store.form()}>
                        {({ processing }) => (
                            <>
                                <input type="hidden" name="url" value={url} />
                                <Button disabled={processing}>Save</Button>
                            </>
                        )}
                    </Form>
                    <Button variant="ghost" asChild>
                        <Link href={bookmarksIndex()}>Cancel</Link>
                    </Button>
                </div>
            </div>
        </>
    );
}

ConfirmCapture.layout = {
    breadcrumbs: [{ title: 'Save this page?', href: '#' }],
};
