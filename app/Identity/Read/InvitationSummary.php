<?php

namespace App\Identity\Read;

/**
 * A pending invitation as shown to the Workspace's Owners.
 */
final readonly class InvitationSummary
{
    public function __construct(
        public string $id,
        public string $email,
        public string $role,
        public string $expiresAt,
    ) {}
}
