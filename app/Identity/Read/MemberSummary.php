<?php

namespace App\Identity\Read;

/**
 * A Member of a Workspace as shown to its Owners.
 */
final readonly class MemberSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public string $role,
    ) {}
}
