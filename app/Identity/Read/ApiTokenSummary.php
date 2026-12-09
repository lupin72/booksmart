<?php

namespace App\Identity\Read;

/**
 * One API Token as its Member sees it. Never carries the token's value.
 */
final readonly class ApiTokenSummary
{
    /**
     * @param  list<string>  $abilities
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $abilities,
        public ?string $lastUsedAt,
        public string $createdAt,
    ) {}
}
