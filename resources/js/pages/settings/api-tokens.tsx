import { Form, Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, store } from '@/routes/api-tokens';

type ApiToken = {
    id: number;
    name: string;
    abilities: string[];
    lastUsedAt: string | null;
    createdAt: string;
};

type Ability = { value: string; label: string };

export default function ApiTokens({
    tokens,
    abilities,
    newToken,
}: {
    tokens: ApiToken[];
    abilities: Ability[];
    newToken: string | null;
}) {
    const labelOf = (value: string) =>
        abilities.find((ability) => ability.value === value)?.label ?? value;

    const revoke = (token: ApiToken) => {
        if (window.confirm(`Revoke the API Token "${token.name}"?`)) {
            router.delete(destroy.url(token.id), { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="API Tokens" />

            <h1 className="sr-only">API Tokens</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="API Tokens"
                    description="Personal tokens that let scripts and clients use the API in this Workspace, limited to the abilities you choose."
                />

                {newToken && (
                    <div
                        className="space-y-2 rounded-md border border-green-600/40 bg-green-50 p-4 dark:bg-green-950/30"
                        data-test="new-api-token"
                    >
                        <p className="text-sm font-medium">
                            Copy your new API Token now. It will not be shown
                            again.
                        </p>
                        <Input
                            readOnly
                            value={newToken}
                            onFocus={(event) => event.currentTarget.select()}
                            className="font-mono"
                        />
                    </div>
                )}

                <Form
                    {...store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="token-name">Name</Label>
                                <Input
                                    id="token-name"
                                    name="name"
                                    required
                                    maxLength={100}
                                    placeholder="e.g. Reading list script"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    Abilities
                                </legend>
                                {abilities.map((ability) => (
                                    <div
                                        key={ability.value}
                                        className="flex items-center gap-2"
                                    >
                                        <Checkbox
                                            id={`ability-${ability.value}`}
                                            name="abilities[]"
                                            value={ability.value}
                                        />
                                        <Label
                                            htmlFor={`ability-${ability.value}`}
                                        >
                                            {ability.label}
                                        </Label>
                                    </div>
                                ))}
                                <InputError
                                    message={
                                        errors.abilities ??
                                        errors['abilities.0']
                                    }
                                />
                            </fieldset>

                            <Button disabled={processing}>Create token</Button>
                        </>
                    )}
                </Form>

                <ul
                    className="divide-y rounded-md border"
                    data-test="api-tokens"
                >
                    {tokens.length === 0 && (
                        <li className="p-4 text-sm text-muted-foreground">
                            No API Tokens yet.
                        </li>
                    )}
                    {tokens.map((token) => (
                        <li
                            key={token.id}
                            className="flex items-center gap-4 p-4"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">
                                    {token.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {token.abilities.map(labelOf).join(', ')}
                                    {' · '}
                                    {token.lastUsedAt
                                        ? `last used ${new Date(token.lastUsedAt).toLocaleString()}`
                                        : 'never used'}
                                </p>
                            </div>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => revoke(token)}
                            >
                                Revoke
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}
