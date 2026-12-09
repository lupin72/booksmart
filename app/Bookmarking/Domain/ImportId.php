<?php

namespace App\Bookmarking\Domain;

use InvalidArgumentException;

final readonly class ImportId
{
    private function __construct(public string $value) {}

    /**
     * @throws InvalidArgumentException when the value is not a UUID
     */
    public static function fromString(string $value): self
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) !== 1) {
            throw new InvalidArgumentException("[{$value}] is not a valid Import id.");
        }

        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
