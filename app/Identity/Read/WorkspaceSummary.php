<?php

namespace App\Identity\Read;

/**
 * A Workspace as shown to one of its Members (e.g. in the Workspace switcher).
 */
final readonly class WorkspaceSummary
{
    public function __construct(
        public string $id,
        public string $name,
        public string $role,
        public bool $current,
    ) {}
}
