<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\InputCheck;
use Booksmart\Contracts\Guardrails\InputGuardrail;

/**
 * Flags Content that mentions "fixture-suspicious".
 */
final readonly class FixtureInputGuardrail implements InputGuardrail
{
    public function check(string $content, GuardrailContext $context): InputCheck
    {
        return str_contains($content, 'fixture-suspicious')
            ? InputCheck::flag($content, 'The fixture Plugin finds this Content suspicious.')
            : InputCheck::pass($content);
    }
}
