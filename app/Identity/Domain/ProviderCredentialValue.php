<?php

namespace App\Identity\Domain;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * The value of one Provider Credential (what the provider issued). It never prints itself: string
 * casts and dumps show a placeholder; call reveal() to use it.
 */
final readonly class ProviderCredentialValue
{
    private function __construct(private string $secret) {}

    public static function fromString(#[SensitiveParameter] string $secret): self
    {
        $secret = trim($secret);

        if ($secret === '') {
            throw new InvalidArgumentException('A Provider Credential needs a key.');
        }

        return new self($secret);
    }

    public function reveal(): string
    {
        return $this->secret;
    }

    public function __toString(): string
    {
        return '[hidden]';
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['secret' => '[hidden]'];
    }
}
