<?php

namespace Booksmart\Contracts\Guardrails;

/**
 * A check on a Bookmark's Content before Enrichment (ADR-0009).
 *
 * Register an implementation by tagging it in your service provider:
 *
 *     $this->app->tag([MyGuardrail::class], InputGuardrail::class);
 *
 * Input Guardrails run in the order they were tagged (the core's first),
 * each receiving the Content as the previous one left it. Return the
 * Content (cleaned if needed) with `InputCheck::pass()`, or
 * `InputCheck::flag()` to mark the Bookmark Flagged with a reason the Member
 * reads. A Flagged Bookmark is still enriched and stays usable.
 */
interface InputGuardrail
{
    public function check(string $content, GuardrailContext $context): InputCheck;
}
