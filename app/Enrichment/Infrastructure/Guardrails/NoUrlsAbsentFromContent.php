<?php

namespace App\Enrichment\Infrastructure\Guardrails;

use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\OutputCheck;
use Booksmart\Contracts\Guardrails\OutputGuardrail;

/**
 * Flags a Digest that links to an address the page never mentions: a sign
 * that injected text steered the model (e.g. towards a phishing link).
 */
final readonly class NoUrlsAbsentFromContent implements OutputGuardrail
{
    private const string URL = '~\b(?:https?://|www\.)[^\s<>"\'`]+~iu';

    public function check(DigestDraft $digest, string $content, GuardrailContext $context): OutputCheck
    {
        $known = self::normalise($content.' '.$context->url);

        foreach ($digest->texts() as $text) {
            preg_match_all(self::URL, $text, $matches);

            foreach ($matches[0] as $url) {
                $url = rtrim($url, '.,;:!?)]}\'"');

                if (! str_contains($known, self::normalise($url))) {
                    return OutputCheck::flag("The Digest links to an address that is not in the page ({$url}).");
                }
            }
        }

        return OutputCheck::pass();
    }

    /**
     * Lowercase, without scheme, "www." or a trailing slash, so that
     * "https://www.example.com/a/" and "example.com/a" compare equal.
     */
    private static function normalise(string $text): string
    {
        $text = (string) preg_replace('~\bhttps?://~i', '', mb_strtolower($text));
        $text = (string) preg_replace('~\bwww\.~', '', $text);

        return rtrim($text, '/');
    }
}
