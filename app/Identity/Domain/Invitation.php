<?php

namespace App\Identity\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * An Owner's invitation for one email address to join a Workspace with a role.
 *
 * The link carries a secret token; only its SHA-256 hash is kept. An
 * invitation works once and only until it expires.
 */
final class Invitation
{
    private function __construct(
        public readonly InvitationId $id,
        public readonly WorkspaceId $workspaceId,
        public readonly string $email,
        public readonly Role $role,
        public readonly string $tokenHash,
        public readonly DateTimeImmutable $expiresAt,
        private ?DateTimeImmutable $acceptedAt,
    ) {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("[{$email}] is not a valid email address.");
        }
    }

    public static function issue(
        InvitationId $id,
        WorkspaceId $workspaceId,
        string $email,
        Role $role,
        string $token,
        DateTimeImmutable $expiresAt,
    ): self {
        return new self($id, $workspaceId, self::normaliseEmail($email), $role, self::hashToken($token), $expiresAt, null);
    }

    /**
     * Rebuild an Invitation from storage. Only repositories call this.
     */
    public static function reconstitute(
        InvitationId $id,
        WorkspaceId $workspaceId,
        string $email,
        Role $role,
        string $tokenHash,
        DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $acceptedAt,
    ): self {
        return new self($id, $workspaceId, $email, $role, $tokenHash, $expiresAt, $acceptedAt);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function isPendingAt(DateTimeImmutable $now): bool
    {
        return $this->acceptedAt === null && $now < $this->expiresAt;
    }

    public function isFor(string $email): bool
    {
        return self::normaliseEmail($email) === $this->email;
    }

    /**
     * @throws InvitationNotPending when it was already accepted or has expired
     */
    public function accept(DateTimeImmutable $now): void
    {
        if (! $this->isPendingAt($now)) {
            throw new InvitationNotPending;
        }

        $this->acceptedAt = $now;
    }

    public function acceptedAt(): ?DateTimeImmutable
    {
        return $this->acceptedAt;
    }
}
