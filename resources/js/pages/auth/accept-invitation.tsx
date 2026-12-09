import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { accept } from '@/routes/invitations';
import type { WorkspaceRole } from '@/types';

type Props = {
    token: string;
    invitation: {
        workspace: string;
        email: string;
        role: WorkspaceRole;
        hasAccount: boolean;
    };
    signedInAs: string | null;
    passwordRules: string;
};

export default function AcceptInvitation({
    token,
    invitation,
    signedInAs,
    passwordRules,
}: Props) {
    const role = invitation.role === 'owner' ? 'an Owner' : 'a Member';
    const signedInAsInvitee =
        signedInAs !== null &&
        signedInAs.toLowerCase() === invitation.email.toLowerCase();

    return (
        <>
            <Head title="Accept invitation" />

            <p
                className="text-center text-sm text-muted-foreground"
                data-test="invitation-summary"
            >
                You are invited to join{' '}
                <span className="font-medium text-foreground">
                    {invitation.workspace}
                </span>{' '}
                as {role} ({invitation.email}).
            </p>

            {signedInAs !== null && !signedInAsInvitee && (
                <p className="text-center text-sm text-destructive">
                    You are logged in as {signedInAs}. Log out and open this
                    link again as {invitation.email} to accept it.
                </p>
            )}

            {signedInAsInvitee && (
                <Form {...accept.form(token)} className="flex flex-col gap-6">
                    {({ processing }) => (
                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                            data-test="accept-invitation-button"
                        >
                            {processing && <Spinner />}
                            Join {invitation.workspace}
                        </Button>
                    )}
                </Form>
            )}

            {signedInAs === null && invitation.hasAccount && (
                <div className="text-center text-sm text-muted-foreground">
                    You already have an account.{' '}
                    <TextLink href={login()}>Log in to accept</TextLink>
                </div>
            )}

            {signedInAs === null && !invitation.hasAccount && (
                <Form
                    {...accept.form(token)}
                    resetOnSuccess={['password', 'password_confirmation']}
                    disableWhileProcessing
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) => (
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    name="name"
                                    placeholder="Full name"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    autoComplete="new-password"
                                    name="password"
                                    placeholder="Password"
                                    passwordrules={passwordRules}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    placeholder="Confirm password"
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                data-test="accept-invitation-button"
                            >
                                {processing && <Spinner />}
                                Create account and join
                            </Button>
                        </div>
                    )}
                </Form>
            )}
        </>
    );
}

AcceptInvitation.layout = {
    title: 'Join a Workspace',
    description: 'Accept your invitation',
};
