<?php

namespace Booksmart\Contracts\Guardrails;

/**
 * The result of an InputGuardrail: the Content to pass on and, when the
 * Guardrail found something suspicious, the reason to Flag the Bookmark.
 */
final readonly class InputCheck
{
    private function __construct(
        public string $content,
        public ?string $flagReason,
    ) {}

    /**
     * @param  string  $content  the Content, cleaned if the Guardrail removed anything
     */
    public static function pass(string $content): self
    {
        return new self($content, null);
    }

    /**
     * @param  string  $reason  shown to the Member, e.g. "The page contains text addressed to an AI model."
     */
    public static function flag(string $content, string $reason): self
    {
        return new self($content, $reason);
    }
}
