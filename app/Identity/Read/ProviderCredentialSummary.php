<?php

namespace App\Identity\Read;

/**
 * Whether a Workspace has a key for one provider. Never carries the key.
 */
final readonly class ProviderCredentialSummary
{
    /**
     * @param  list<string>  $powers
     */
    public function __construct(
        public string $provider,
        public string $label,
        public array $powers,
        public bool $configured,
        public ?string $updatedAt,
    ) {}
}
