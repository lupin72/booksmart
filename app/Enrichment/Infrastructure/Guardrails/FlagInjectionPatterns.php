<?php

namespace App\Enrichment\Infrastructure\Guardrails;

use App\Enrichment\Domain\InjectionPatterns;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\InputCheck;
use Booksmart\Contracts\Guardrails\InputGuardrail;

/**
 * Flags Content that carries a known prompt injection phrasing. The Content
 * is still enriched: it is delimited from the instructions and the model has
 * no tools, so the Flag tells the Member to double-check the Digest.
 */
final readonly class FlagInjectionPatterns implements InputGuardrail
{
    public function check(string $content, GuardrailContext $context): InputCheck
    {
        $injection = InjectionPatterns::firstIn($content);

        return $injection === null
            ? InputCheck::pass($content)
            : InputCheck::flag($content, "The page contains text addressed to an AI model (\"{$injection}\").");
    }
}
