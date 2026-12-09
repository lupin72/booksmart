import { Form, Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, update } from '@/routes/provider-credentials';

type ProviderCredential = {
    provider: string;
    label: string;
    powers: string[];
    configured: boolean;
    updatedAt: string | null;
};

export default function ProviderCredentials({
    providers,
}: {
    providers: ProviderCredential[];
}) {
    const remove = (credential: ProviderCredential) => {
        if (window.confirm(`Remove the ${credential.label} key?`)) {
            router.delete(destroy.url(credential.provider), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="AI providers" />

            <h1 className="sr-only">AI providers</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="AI providers"
                    description="Keys this Workspace uses to pay for its own Processing. They are stored encrypted and never shown again."
                />

                <ul
                    className="divide-y rounded-md border"
                    data-test="provider-credentials"
                >
                    {providers.map((credential) => (
                        <li
                            key={credential.provider}
                            className="space-y-3 p-4"
                            data-test={`provider-${credential.provider}`}
                        >
                            <div className="flex items-center gap-4">
                                <div className="min-w-0 flex-1">
                                    <p className="text-sm font-medium">
                                        {credential.label}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Used for {credential.powers.join(', ')}
                                        {' · '}
                                        {credential.configured &&
                                        credential.updatedAt
                                            ? `key set on ${new Date(credential.updatedAt).toLocaleDateString()}`
                                            : 'no key'}
                                    </p>
                                </div>
                                {credential.configured && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => remove(credential)}
                                    >
                                        Remove
                                    </Button>
                                )}
                            </div>

                            <Form
                                {...update.form(credential.provider)}
                                options={{ preserveScroll: true }}
                                resetOnSuccess
                                className="flex flex-col gap-2"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <Label
                                            htmlFor={`key-${credential.provider}`}
                                            className="sr-only"
                                        >
                                            {credential.label} key
                                        </Label>
                                        <div className="flex gap-2">
                                            <Input
                                                id={`key-${credential.provider}`}
                                                type="password"
                                                name="key"
                                                autoComplete="off"
                                                required
                                                placeholder={
                                                    credential.configured
                                                        ? 'Paste a new key to replace it'
                                                        : 'Paste the API key'
                                                }
                                            />
                                            <Button disabled={processing}>
                                                {credential.configured
                                                    ? 'Replace'
                                                    : 'Save'}
                                            </Button>
                                        </div>
                                        <InputError message={errors.key} />
                                    </>
                                )}
                            </Form>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}
