<?php

namespace Booksmart\Contracts\Guardrails;

/**
 * A check on the Digest the AI model wrote, after Enrichment (ADR-0009).
 *
 * Declare an implementation in your Plugin's `Plugins\Extensions`
 * (`outputGuardrails: [MyGuardrail::class]`); it checks the Digests of
 * Workspaces that enabled the Plugin.
 *
 * Output Guardrails run after the core's, in the order declared; the core's
 * schema check runs first, so later Guardrails see a Digest with every required
 * field. Return `OutputCheck::pass()`, `OutputCheck::flag()` to mark the
 * Bookmark Flagged with a reason (it stays usable), or
 * `OutputCheck::invalid()` when the Digest cannot be used at all: the model
 * is asked once more, then the Bookmark Fails at Enriching.
 */
interface OutputGuardrail
{
    /**
     * @param  string  $content  the Content the Digest was written from (after the input Guardrails)
     */
    public function check(DigestDraft $digest, string $content, GuardrailContext $context): OutputCheck;
}
