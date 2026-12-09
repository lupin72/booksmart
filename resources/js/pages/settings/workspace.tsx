import { Form, Head, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
import { Label } from '@/components/ui/label';
import { destroy, edit, exportMethod } from '@/routes/workspace';

export default function WorkspaceData() {
    const { currentWorkspace } = usePage().props;
    const passwordInput = useRef<HTMLInputElement>(null);
    const [exporting, setExporting] = useState(false);
    const name = currentWorkspace?.name ?? 'this Workspace';

    return (
        <>
            <Head title="Workspace data" />

            <h1 className="sr-only">Workspace data</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Export"
                    description="Download every Bookmark of this Workspace with its Digest, tags, Content and stored files, as a zip archive."
                />
                <p className="text-sm text-muted-foreground">
                    The export is prepared in the background. We email you a
                    download link when it is ready; the link works for a limited
                    time.
                </p>
                <Button
                    variant="outline"
                    disabled={exporting}
                    data-test="export-workspace-button"
                    onClick={() =>
                        router.post(
                            exportMethod.url(),
                            {},
                            {
                                preserveScroll: true,
                                onStart: () => setExporting(true),
                                onFinish: () => setExporting(false),
                            },
                        )
                    }
                >
                    Export {name}
                </Button>
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Delete Workspace"
                    description="Delete this Workspace and everything in it for all its Members."
                />
                <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                    <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                        <p className="font-medium">Warning</p>
                        <p className="text-sm">
                            Every Bookmark, Digest, tag, stored file, Template,
                            AI provider key and invitation of {name} is deleted
                            for good, and its Members lose access. Their other
                            Workspaces are not affected. This cannot be undone.
                        </p>
                    </div>

                    <Dialog>
                        <DialogTrigger asChild>
                            <Button
                                variant="destructive"
                                data-test="delete-workspace-button"
                            >
                                Delete Workspace
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>Delete {name}?</DialogTitle>
                            <DialogDescription>
                                Everything in this Workspace is deleted for
                                good. Enter your password to confirm.
                            </DialogDescription>

                            <Form
                                {...destroy.form()}
                                options={{ preserveScroll: true }}
                                onError={() => passwordInput.current?.focus()}
                                resetOnSuccess
                                className="space-y-6"
                            >
                                {({
                                    resetAndClearErrors,
                                    processing,
                                    errors,
                                }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor="workspace-password"
                                                className="sr-only"
                                            >
                                                Password
                                            </Label>

                                            <PasswordInput
                                                id="workspace-password"
                                                name="password"
                                                ref={passwordInput}
                                                placeholder="Password"
                                                autoComplete="current-password"
                                            />

                                            <InputError
                                                message={errors.password}
                                            />
                                        </div>

                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button
                                                    variant="secondary"
                                                    onClick={() =>
                                                        resetAndClearErrors()
                                                    }
                                                >
                                                    Cancel
                                                </Button>
                                            </DialogClose>

                                            <Button
                                                variant="destructive"
                                                disabled={processing}
                                                asChild
                                            >
                                                <button
                                                    type="submit"
                                                    data-test="confirm-delete-workspace-button"
                                                >
                                                    Delete Workspace
                                                </button>
                                            </Button>
                                        </DialogFooter>
                                    </>
                                )}
                            </Form>
                        </DialogContent>
                    </Dialog>
                </div>
            </div>
        </>
    );
}

WorkspaceData.layout = {
    breadcrumbs: [
        {
            title: 'Workspace data',
            href: edit(),
        },
    ],
};
