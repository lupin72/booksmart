<?php

namespace Booksmart\Contracts\Guardrails;

/**
 * A check on a Bookmark's Content before Enrichment (ADR-0009).
 *
 * Declare an implementation in your Plugin's `Plugins\Extensions`
 * (`inputGuardrails: [MyGuardrail::class]`); it checks the Bookmarks of
 * Workspaces that enabled the Plugin.
 *
 * Input Guardrails run after the core's, in the order declared,
 * each receiving the Content as the previous one left it. Return the
 * Content (cleaned if needed) with `InputCheck::pass()`, or
 * `InputCheck::flag()` to mark the Bookmark Flagged with a reason the Member
 * reads. A Flagged Bookmark is still enriched and stays usable.
 */
interface InputGuardrail
{
    public function check(string $content, GuardrailContext $context): InputCheck;
}
