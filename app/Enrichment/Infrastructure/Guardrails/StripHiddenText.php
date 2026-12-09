<?php

namespace App\Enrichment\Infrastructure\Guardrails;

use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\InputCheck;
use Booksmart\Contracts\Guardrails\InputGuardrail;

/**
 * Removes what a reader cannot see but a model would read: invisible and
 * formatting characters (zero-width, bidirectional overrides, Unicode tag
 * characters used for "ASCII smuggling", invisible variation selectors) and,
 * when the Content still carries markup, comments and hidden elements.
 */
final readonly class StripHiddenText implements InputGuardrail
{
    /**
     * Format (Cf) characters except the zero-width (non-)joiners that emoji
     * and some scripts need, control characters except tab and newlines, and
     * the supplementary variation selectors.
     */
    private const string INVISIBLE = '/(?![\x{200C}\x{200D}])\p{Cf}|(?![\t\n\r])\p{Cc}|[\x{E0100}-\x{E01EF}]/u';

    private const string HIDDEN_STYLE = '(?:display\s*:\s*none|visibility\s*:\s*hidden|font-size\s*:\s*0(?![.\d]*[1-9])|opacity\s*:\s*0(?![.\d]*[1-9]))';

    public function check(string $content, GuardrailContext $context): InputCheck
    {
        if (str_contains($content, '<')) {
            $content = $this->stripHiddenMarkup($content);
        }

        return InputCheck::pass((string) preg_replace(self::INVISIBLE, '', $content));
    }

    private function stripHiddenMarkup(string $content): string
    {
        $content = (string) preg_replace('/<!--.*?(?:-->|$)/su', '', $content);

        $hiddenElement = '#<([a-z][a-z0-9-]*)\b(?=[^>]*(?:\shidden(?=[\s/>=])|\saria-hidden\s*=\s*["\']?true|\sstyle\s*=\s*(["\'])[^>]*?'.self::HIDDEN_STYLE.'))[^>]*>.*?</\1\s*>#isu';

        do {
            $before = $content;
            $content = (string) preg_replace($hiddenElement, '', $content);
        } while ($content !== $before);

        return $content;
    }
}
