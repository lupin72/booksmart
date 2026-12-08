import { Head, router, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, reprocess, update } from '@/routes/templates';
import { update as updateLanguage } from '@/routes/workspace-language';

type CustomFieldType = 'text' | 'list';

type CustomField = {
    name: string;
    type: CustomFieldType;
    description: string;
};

type Template = {
    contentType: string;
    version: number;
    instructions: string;
    customFields: CustomField[];
};

type Language = {
    code: string;
    name: string;
};

const selectClassName =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

const textareaClassName =
    'min-h-28 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs';

const contentTypeNames: Record<string, string> = {
    article: 'Articles',
    video: 'Videos',
    pdf: 'PDFs',
    post: 'Posts',
};

export default function Templates({
    templates,
    workspaceLanguage,
    languages,
    maxCustomFields,
    outOfDateBookmarks,
}: {
    templates: Template[];
    workspaceLanguage: string;
    languages: Language[];
    maxCustomFields: number;
    outOfDateBookmarks: number;
}) {
    return (
        <>
            <Head title="Templates" />

            <h1 className="sr-only">Templates</h1>

            <WorkspaceLanguageForm
                workspaceLanguage={workspaceLanguage}
                languages={languages}
            />

            <div className="space-y-4">
                <Heading
                    variant="small"
                    title="Out-of-date Digests"
                    description="Editing a Template never Reprocesses Bookmarks on its own. Reprocess them when you choose."
                />
                <div className="flex items-center gap-4">
                    <p className="text-sm" data-test="out-of-date-bookmarks">
                        {outOfDateBookmarks === 1
                            ? '1 Bookmark has a Digest from an older Template.'
                            : `${outOfDateBookmarks} Bookmarks have a Digest from an older Template.`}
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={outOfDateBookmarks === 0}
                        onClick={() =>
                            router.post(
                                reprocess.url(),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Reprocess with new Template
                    </Button>
                </div>
            </div>

            {templates.map((template) => (
                <TemplateForm
                    key={`${template.contentType}-${template.version}`}
                    template={template}
                    maxCustomFields={maxCustomFields}
                />
            ))}
        </>
    );
}

function WorkspaceLanguageForm({
    workspaceLanguage,
    languages,
}: {
    workspaceLanguage: string;
    languages: Language[];
}) {
    const form = useForm({ language: workspaceLanguage });

    return (
        <div className="space-y-4">
            <Heading
                variant="small"
                title="Workspace Language"
                description="Every new Digest is written in this language, whatever the language of the page."
            />
            <form
                className="flex items-end gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(updateLanguage.url(), { preserveScroll: true });
                }}
            >
                <div className="grid gap-2">
                    <Label htmlFor="language">Language</Label>
                    <select
                        id="language"
                        name="language"
                        className={selectClassName}
                        value={form.data.language}
                        onChange={(event) =>
                            form.setData('language', event.target.value)
                        }
                    >
                        {languages.map((language) => (
                            <option key={language.code} value={language.code}>
                                {language.name}
                            </option>
                        ))}
                    </select>
                </div>
                <Button disabled={form.processing}>Save language</Button>
            </form>
            <InputError message={form.errors.language} />
        </div>
    );
}

function TemplateForm({
    template,
    maxCustomFields,
}: {
    template: Template;
    maxCustomFields: number;
}) {
    const form = useForm({
        instructions: template.instructions,
        customFields: template.customFields,
    });
    const name = contentTypeNames[template.contentType] ?? template.contentType;
    const errors = form.errors as Record<string, string | undefined>;
    const id = `template-${template.contentType}`;

    const setField = (index: number, change: Partial<CustomField>) => {
        form.setData(
            'customFields',
            form.data.customFields.map((field, i) =>
                i === index ? { ...field, ...change } : field,
            ),
        );
    };

    return (
        <form
            className="space-y-4"
            aria-label={`${name} Template`}
            data-test={id}
            onSubmit={(event) => {
                event.preventDefault();
                form.put(update.url(template.contentType), {
                    preserveScroll: true,
                });
            }}
        >
            <Heading
                variant="small"
                title={`${name} Template`}
                description={`Version ${template.version}. Tone, length and focus of the Digest.`}
            />

            <div className="grid gap-2">
                <Label htmlFor={`${id}-instructions`}>Instructions</Label>
                <textarea
                    id={`${id}-instructions`}
                    name="instructions"
                    className={textareaClassName}
                    value={form.data.instructions}
                    onChange={(event) =>
                        form.setData('instructions', event.target.value)
                    }
                />
                <InputError message={errors.instructions} />
            </div>

            <div className="space-y-2">
                <Label>
                    Custom Fields ({form.data.customFields.length} of{' '}
                    {maxCustomFields})
                </Label>
                {form.data.customFields.map((field, index) => (
                    <div
                        key={index}
                        className="flex flex-col gap-2 sm:flex-row sm:items-center"
                    >
                        <Input
                            aria-label={`Custom Field ${index + 1} name`}
                            placeholder="Name, e.g. Action items"
                            value={field.name}
                            onChange={(event) =>
                                setField(index, { name: event.target.value })
                            }
                        />
                        <select
                            aria-label={`Custom Field ${index + 1} type`}
                            className={selectClassName}
                            value={field.type}
                            onChange={(event) =>
                                setField(index, {
                                    type: event.target.value as CustomFieldType,
                                })
                            }
                        >
                            <option value="text">Text</option>
                            <option value="list">List</option>
                        </select>
                        <Input
                            aria-label={`Custom Field ${index + 1} description`}
                            placeholder="What to put in it (optional)"
                            value={field.description}
                            onChange={(event) =>
                                setField(index, {
                                    description: event.target.value,
                                })
                            }
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                form.setData(
                                    'customFields',
                                    form.data.customFields.filter(
                                        (_, i) => i !== index,
                                    ),
                                )
                            }
                        >
                            Remove
                        </Button>
                    </div>
                ))}
                <InputError
                    message={
                        errors.customFields ??
                        Object.entries(errors).find(([key]) =>
                            key.startsWith('customFields.'),
                        )?.[1]
                    }
                />
                {form.data.customFields.length < maxCustomFields && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            form.setData('customFields', [
                                ...form.data.customFields,
                                { name: '', type: 'text', description: '' },
                            ])
                        }
                    >
                        Add Custom Field
                    </Button>
                )}
            </div>

            <Button disabled={form.processing}>Save {name} Template</Button>
        </form>
    );
}

Templates.layout = {
    breadcrumbs: [
        {
            title: 'Templates',
            href: index(),
        },
    ],
};
