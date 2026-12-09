<?php

namespace App\Enrichment\Infrastructure\Guardrails;

use App\Enrichment\Domain\LanguageGuess;
use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\OutputCheck;
use Booksmart\Contracts\Guardrails\OutputGuardrail;

/**
 * Flags a Digest clearly written in another language than the Workspace
 * Language: the model was told which language to use, so ignoring it hints
 * that something in the Content steered it.
 */
final readonly class ExpectedLanguage implements OutputGuardrail
{
    public function check(DigestDraft $digest, string $content, GuardrailContext $context): OutputCheck
    {
        if (! LanguageGuess::knows($context->workspaceLanguage)) {
            return OutputCheck::pass();
        }

        $keyPoints = is_array($digest->output['key_points'] ?? null) ? $digest->output['key_points'] : [];
        $prose = new DigestDraft([$digest->output['summary'] ?? null, $keyPoints])->texts();

        $guess = LanguageGuess::of(implode("\n", $prose));

        return $guess === null || $guess === strtolower(substr($context->workspaceLanguage, 0, 2))
            ? OutputCheck::pass()
            : OutputCheck::flag("The Digest is not written in the Workspace Language ({$context->workspaceLanguage}).");
    }
}
