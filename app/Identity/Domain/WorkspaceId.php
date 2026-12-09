<?php

namespace App\Identity\Domain;

use InvalidArgumentException;

/**
 * Identity of a Workspace: the tenant key every tenant-owned row carries (ADR-0002).
 */
final readonly class WorkspaceId
{
    private function __construct(public string $value) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) !== 1) {
            throw new InvalidArgumentException("[{$value}] is not a valid Workspace id.");
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
