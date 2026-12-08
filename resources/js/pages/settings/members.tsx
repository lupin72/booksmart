import { Form, Head, router, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    destroy as revokeInvitation,
    store as storeInvitation,
} from '@/routes/invitations';
import {
    destroy as removeMember,
    index,
    update as updateMember,
} from '@/routes/members';
import type { WorkspaceRole } from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    role: WorkspaceRole;
};

type PendingInvitation = {
    id: string;
    email: string;
    role: WorkspaceRole;
    expiresAt: string;
};

const selectClassName =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function Members({
    members,
    invitations,
}: {
    members: Member[];
    invitations: PendingInvitation[];
}) {
    const { auth, errors } = usePage().props;
    const pageErrors = errors as Record<string, string | undefined>;

    const changeRole = (member: Member, role: string) => {
        router.patch(
            updateMember.url(member.id),
            { role },
            { preserveScroll: true },
        );
    };

    const remove = (member: Member) => {
        const who = member.id === auth.user.id ? 'yourself' : member.name;

        if (window.confirm(`Remove ${who} from this Workspace?`)) {
            router.delete(removeMember.url(member.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Members" />

            <h1 className="sr-only">Members</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Members"
                    description="People in this Workspace. Owners manage settings and invitations."
                />

                <InputError message={pageErrors.role ?? pageErrors.member} />

                <ul className="divide-y rounded-md border" data-test="members">
                    {members.map((member) => (
                        <li
                            key={member.id}
                            className="flex items-center gap-4 p-3"
                            data-test={`member-${member.email}`}
                        >
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium">
                                    {member.name}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {member.email}
                                </p>
                            </div>
                            <select
                                aria-label={`Role of ${member.name}`}
                                className={selectClassName}
                                value={member.role}
                                onChange={(event) =>
                                    changeRole(member, event.target.value)
                                }
                            >
                                <option value="owner">Owner</option>
                                <option value="member">Member</option>
                            </select>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => remove(member)}
                            >
                                Remove
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Invite someone"
                    description="They get an email with a link that works once and expires."
                />

                <Form
                    {...storeInvitation.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ processing, errors: formErrors }) => (
                        <>
                            <div className="flex flex-col gap-4 sm:flex-row sm:items-end">
                                <div className="grid flex-1 gap-2">
                                    <Label htmlFor="email">Email address</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        required
                                        placeholder="email@example.com"
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="role">Role</Label>
                                    <select
                                        id="role"
                                        name="role"
                                        defaultValue="member"
                                        className={selectClassName}
                                    >
                                        <option value="member">Member</option>
                                        <option value="owner">Owner</option>
                                    </select>
                                </div>
                                <Button
                                    disabled={processing}
                                    data-test="send-invitation-button"
                                >
                                    Send invitation
                                </Button>
                            </div>
                            <InputError message={formErrors.email} />
                            <InputError message={formErrors.role} />
                        </>
                    )}
                </Form>

                {invitations.length > 0 && (
                    <ul
                        className="divide-y rounded-md border"
                        data-test="pending-invitations"
                    >
                        {invitations.map((invitation) => (
                            <li
                                key={invitation.id}
                                className="flex items-center gap-4 p-3"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-medium">
                                        {invitation.email}
                                    </p>
                                    <p className="text-xs text-muted-foreground capitalize">
                                        {invitation.role} · expires{' '}
                                        {new Date(
                                            invitation.expiresAt,
                                        ).toLocaleDateString()}
                                    </p>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        router.delete(
                                            revokeInvitation.url(invitation.id),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Revoke
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

Members.layout = {
    breadcrumbs: [
        {
            title: 'Members',
            href: index(),
        },
    ],
};
