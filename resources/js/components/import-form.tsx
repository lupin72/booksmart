import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/imports';

export type ImportSource = { id: string; name: string };

/**
 * Import a file through one of the Sources of the Workspace's enabled Plugins.
 */
export function ImportForm({ sources }: { sources: ImportSource[] }) {
    if (sources.length === 0) {
        return null;
    }

    return (
        <details className="rounded-md border p-3 text-sm">
            <summary className="cursor-pointer font-medium">Import</summary>
            <Form
                {...store.form()}
                resetOnSuccess
                className="mt-3 flex flex-col gap-2 sm:flex-row sm:items-start"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-1">
                            <Label htmlFor="import-source" className="sr-only">
                                Source
                            </Label>
                            <select
                                id="import-source"
                                name="source"
                                className="h-9 rounded-md border bg-transparent px-3"
                                defaultValue={sources[0].id}
                            >
                                {sources.map((source) => (
                                    <option key={source.id} value={source.id}>
                                        {source.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.source} />
                        </div>
                        <div className="grid flex-1 gap-1">
                            <Label htmlFor="import-file" className="sr-only">
                                File
                            </Label>
                            <Input
                                id="import-file"
                                name="file"
                                type="file"
                                required
                            />
                            <InputError message={errors.file} />
                        </div>
                        <Button type="submit" disabled={processing}>
                            Import
                        </Button>
                    </>
                )}
            </Form>
        </details>
    );
}
