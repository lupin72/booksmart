<?php

namespace App\Identity\Infrastructure;

use App\Identity\Domain\Invitation;
use App\Identity\Domain\InvitationId;
use App\Identity\Domain\InvitationRepository;
use App\Identity\Domain\Role;
use App\Identity\Domain\WorkspaceId;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

final readonly class DatabaseInvitationRepository implements InvitationRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function nextIdentity(): InvitationId
    {
        return InvitationId::fromString(Str::uuid7()->toString());
    }

    public function findByToken(string $token): ?Invitation
    {
        return $this->hydrate($this->table()->where('token_hash', Invitation::hashToken($token))->lockForUpdate());
    }

    public function findIn(WorkspaceId $workspaceId, InvitationId $id): ?Invitation
    {
        return $this->hydrate($this->table()->where('workspace_id', $workspaceId->value)->where('id', $id->value));
    }

    public function save(Invitation $invitation): void
    {
        $now = now();

        $this->table()->upsert([[
            'id' => $invitation->id->value,
            'workspace_id' => $invitation->workspaceId->value,
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'token_hash' => $invitation->tokenHash,
            'expires_at' => $invitation->expiresAt,
            'accepted_at' => $invitation->acceptedAt(),
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['id'], ['accepted_at', 'updated_at']);
    }

    public function delete(Invitation $invitation): void
    {
        $this->table()->where('id', $invitation->id->value)->delete();
    }

    public function deletePendingFor(WorkspaceId $workspaceId, string $email): void
    {
        $this->table()
            ->where('workspace_id', $workspaceId->value)
            ->where('email', Invitation::normaliseEmail($email))
            ->whereNull('accepted_at')
            ->delete();
    }

    private function table(): Builder
    {
        return $this->db->table('workspace_invitations');
    }

    private function hydrate(Builder $query): ?Invitation
    {
        /** @var object{id: string, workspace_id: string, email: string, role: string, token_hash: string, expires_at: string, accepted_at: string|null}|null $row */
        $row = $query->first();

        if ($row === null) {
            return null;
        }

        return Invitation::reconstitute(
            InvitationId::fromString($row->id),
            WorkspaceId::fromString($row->workspace_id),
            $row->email,
            Role::from($row->role),
            $row->token_hash,
            new DateTimeImmutable($row->expires_at),
            $row->accepted_at === null ? null : new DateTimeImmutable($row->accepted_at),
        );
    }
}
