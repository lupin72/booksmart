import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { approve, deny } from '@/routes/connect-extension';

type Props = {
    client: string;
    redirect_uri: string;
    state: string;
    redirectHost: string;
    workspace: string;
    abilities: string[];
};

export default function ConnectExtension({
    client,
    redirect_uri,
    state,
    redirectHost,
    workspace,
    abilities,
}: Props) {
    const hidden = (
        <>
            <input type="hidden" name="client" value={client} />
            <input type="hidden" name="redirect_uri" value={redirect_uri} />
            <input type="hidden" name="state" value={state} />
        </>
    );

    return (
        <>
            <Head title="Connect an extension" />

            <div className="mx-auto w-full max-w-lg space-y-6 p-6">
                <Heading
                    title={`Connect ${client}?`}
                    description={`It asks for an API Token in the Workspace "${workspace}".`}
                />

                <div className="space-y-2 rounded-md border p-4 text-sm">
                    <p>If you approve, it will be able to:</p>
                    <ul className="list-disc pl-5">
                        {abilities.map((ability) => (
                            <li key={ability}>{ability}</li>
                        ))}
                    </ul>
                    <p className="text-muted-foreground">
                        The token is sent to{' '}
                        <span className="font-mono">{redirectHost}</span>. You
                        can revoke it any time under Settings › API Tokens.
                    </p>
                </div>

                <div className="flex gap-2">
                    <Form {...approve.form()}>
                        {({ processing }) => (
                            <>
                                {hidden}
                                <Button disabled={processing}>Approve</Button>
                            </>
                        )}
                    </Form>
                    <Form {...deny.form()}>
                        {({ processing }) => (
                            <>
                                {hidden}
                                <Button variant="ghost" disabled={processing}>
                                    Decline
                                </Button>
                            </>
                        )}
                    </Form>
                </div>
            </div>
        </>
    );
}

ConnectExtension.layout = {
    breadcrumbs: [{ title: 'Connect an extension', href: '#' }],
};
