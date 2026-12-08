<?php

namespace App\Identity\Domain;

use InvalidArgumentException;

final readonly class InvitationId
{
    private function __construct(public string $value) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) !== 1) {
            throw new InvalidArgumentException("[{$value}] is not a valid Invitation id.");
        }

        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
