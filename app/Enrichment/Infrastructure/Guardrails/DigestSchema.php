<?php

namespace App\Enrichment\Infrastructure\Guardrails;

use App\Enrichment\Domain\Digest;
use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\OutputCheck;
use Booksmart\Contracts\Guardrails\OutputGuardrail;
use InvalidArgumentException;

/**
 * The first output Guardrail: a Digest without the Digest's fields and types
 * cannot be used (asked for once more, then the step Fails).
 */
final readonly class DigestSchema implements OutputGuardrail
{
    public function check(DigestDraft $digest, string $content, GuardrailContext $context): OutputCheck
    {
        try {
            Digest::fromModelOutput($digest->output);
        } catch (InvalidArgumentException $e) {
            return OutputCheck::invalid($e->getMessage());
        }

        return OutputCheck::pass();
    }
}
