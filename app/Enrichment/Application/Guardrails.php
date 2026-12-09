<?php

namespace App\Enrichment\Application;

use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\InputGuardrail;
use Booksmart\Contracts\Guardrails\OutputGuardrail;

/**
 * The input and output Guardrail chains around Enrichment (ADR-0009): every
 * InputGuardrail and OutputGuardrail tagged in the container (core and
 * Plugins), in the order they were tagged.
 */
final readonly class Guardrails
{
    /**
     * @param  list<InputGuardrail>  $input
     * @param  list<OutputGuardrail>  $output
     */
    public function __construct(
        private array $input,
        private array $output,
    ) {}

    /**
     * Run the input chain: the Content to enrich and why to Flag the Bookmark.
     */
    public function screenContent(string $content, GuardrailContext $context): ScreenedContent
    {
        $reasons = [];

        foreach ($this->input as $guardrail) {
            $check = $guardrail->check($content, $context);
            $content = $check->content;

            if ($check->flagReason !== null) {
                $reasons[] = $check->flagReason;
            }
        }

        return new ScreenedContent($content, $reasons);
    }

    /**
     * Run the output chain. It stops at the first Guardrail that finds the
     * Digest invalid, so later ones only see a Digest that has its shape.
     */
    public function reviewDigest(DigestDraft $digest, string $content, GuardrailContext $context): DigestReview
    {
        $reasons = [];

        foreach ($this->output as $guardrail) {
            $check = $guardrail->check($digest, $content, $context);

            if ($check->invalidReason !== null) {
                return new DigestReview($check->invalidReason, $reasons);
            }

            if ($check->flagReason !== null) {
                $reasons[] = $check->flagReason;
            }
        }

        return new DigestReview(null, $reasons);
    }
}
