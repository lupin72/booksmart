<?php

namespace App\Identity\Application;

use App\Identity\Domain\Invitation;
use App\Identity\Domain\InvitationNotPending;
use App\Identity\Domain\InvitationRepository;
use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceRepository;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Joining a Workspace through an invitation link: the only way in for
 * everyone after the Instance Admin on a self-hosted installation, so it
 * creates the account when the invitee has none (registration stays closed).
 * The Workspace joined becomes the user's current one.
 */
final readonly class AcceptInvitation
{
    public function __construct(
        private InvitationRepository $invitations,
        private WorkspaceRepository $workspaces,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws InvitationNotPending when the link is unknown, used or expired
     * @throws InvitationForSomeoneElse when the user's email is not the invited one
     */
    public function asUser(string $token, User $user): void
    {
        $this->db->transaction(function () use ($token, $user): void {
            $invitation = $this->pending($token);

            if (! $invitation->isFor($user->email)) {
                throw new InvitationForSomeoneElse;
            }

            $this->join($invitation, $user);
        });
    }

    /**
     * Create the invitee's account (its email is verified by the link itself) and join.
     *
     * @throws InvitationNotPending when the link is unknown, used or expired
     * @throws InviteeHasAnAccount when the invited email already has an account: accept with asUser()
     */
    public function asNewUser(string $token, string $name, string $password): User
    {
        return $this->db->transaction(function () use ($token, $name, $password): User {
            $invitation = $this->pending($token);

            if (User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists()) {
                throw new InviteeHasAnAccount;
            }

            $user = new User(['name' => $name, 'email' => $invitation->email, 'password' => $password]);
            $user->forceFill(['email_verified_at' => now(), 'is_instance_admin' => false])->save();

            $this->join($invitation, $user);

            return $user;
        });
    }

    private function pending(string $token): Invitation
    {
        $invitation = $this->invitations->findByToken($token);

        if ($invitation === null || ! $invitation->isPendingAt(new DateTimeImmutable)) {
            throw new InvitationNotPending;
        }

        return $invitation;
    }

    private function join(Invitation $invitation, User $user): void
    {
        $invitation->accept(new DateTimeImmutable);
        $this->invitations->save($invitation);

        $workspace = $this->workspaces->findForUpdate($invitation->workspaceId) ?? throw new InvitationNotPending;
        $member = new UserId($user->id);

        if (! $workspace->hasMember($member)) {
            $workspace->addMember($member, $invitation->role);
            $this->workspaces->save($workspace);
        }

        $user->forceFill(['current_workspace_id' => $workspace->id->value])->save();
    }
}
