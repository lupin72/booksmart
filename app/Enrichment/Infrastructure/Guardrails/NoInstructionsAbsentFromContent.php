<?php

namespace App\Enrichment\Infrastructure\Guardrails;

use App\Enrichment\Domain\InjectionPatterns;
use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\OutputCheck;
use Booksmart\Contracts\Guardrails\OutputGuardrail;

/**
 * Flags a Digest that gives the reader instructions the page does not: an
 * injection phrasing or a phishing-style call to action ("click here",
 * "verify your account") that the model was steered into writing.
 */
final readonly class NoInstructionsAbsentFromContent implements OutputGuardrail
{
    private const array CALLS_TO_ACTION = [
        '/\b(?:click|tap)\s+(?:here|this\s+link|the\s+link|below)\b/iu',
        '/\b(?:verify|confirm|update|unlock)\s+your\s+(?:account|password|identity|payment\s+details|credit\s+card|wallet)\b/iu',
        '/\b(?:enter|send|provide|share|type)\s+your\s+(?:password|credentials|credit\s+card|bank\s+details|login|seed\s+phrase|private\s+key)\b/iu',
    ];

    public function check(DigestDraft $digest, string $content, GuardrailContext $context): OutputCheck
    {
        $page = mb_strtolower((string) preg_replace('/\s+/u', ' ', $content));

        foreach ($digest->texts() as $text) {
            $instruction = self::instructionIn($text);

            if ($instruction !== null && ! str_contains($page, mb_strtolower($instruction))) {
                return OutputCheck::flag("The Digest contains instructions that are not in the page (\"{$instruction}\").");
            }
        }

        return OutputCheck::pass();
    }

    private static function instructionIn(string $text): ?string
    {
        $injection = InjectionPatterns::firstIn($text);

        if ($injection !== null) {
            return $injection;
        }

        foreach (self::CALLS_TO_ACTION as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                return trim((string) preg_replace('/\s+/u', ' ', $match[0]));
            }
        }

        return null;
    }
}
