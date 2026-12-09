<?php

namespace Booksmart\Contracts\Guardrails;

/**
 * The result of an OutputGuardrail.
 */
final readonly class OutputCheck
{
    private function __construct(
        public ?string $flagReason,
        public ?string $invalidReason,
    ) {}

    public static function pass(): self
    {
        return new self(null, null);
    }

    /**
     * The Digest is usable but suspicious: the Bookmark is Flagged with the reason.
     */
    public static function flag(string $reason): self
    {
        return new self($reason, null);
    }

    /**
     * The Digest cannot be used: the model is asked again once, then the step Fails.
     */
    public static function invalid(string $reason): self
    {
        return new self(null, $reason);
    }

    public function isInvalid(): bool
    {
        return $this->invalidReason !== null;
    }
}
