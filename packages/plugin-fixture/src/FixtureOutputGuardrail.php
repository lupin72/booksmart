<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\OutputCheck;
use Booksmart\Contracts\Guardrails\OutputGuardrail;

/**
 * Flags a Digest whose text mentions "fixture-doubt".
 */
final readonly class FixtureOutputGuardrail implements OutputGuardrail
{
    public function check(DigestDraft $digest, string $content, GuardrailContext $context): OutputCheck
    {
        foreach ($digest->texts() as $text) {
            if (str_contains($text, 'fixture-doubt')) {
                return OutputCheck::flag('The fixture Plugin doubts this Digest.');
            }
        }

        return OutputCheck::pass();
    }
}
