<?php

namespace App\Enrichment\Infrastructure\Guardrails;

use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\OutputCheck;
use Booksmart\Contracts\Guardrails\OutputGuardrail;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Flags a Digest far longer than one asked for (a 2-3 sentence summary and
 * short key points), e.g. one that copies injected text from the Content
 * (config: booksmart.guardrails).
 */
final readonly class ExpectedLength implements OutputGuardrail
{
    public function __construct(private Config $config) {}

    public function check(DigestDraft $digest, string $content, GuardrailContext $context): OutputCheck
    {
        $summary = $digest->output['summary'] ?? '';
        $keyPoints = is_array($digest->output['key_points'] ?? null) ? $digest->output['key_points'] : [];
        $longestKeyPoint = max([0, ...array_map(fn (mixed $point) => is_string($point) ? mb_strlen($point) : 0, $keyPoints)]);

        $tooLong = (is_string($summary) && mb_strlen($summary) > $this->config->integer('booksmart.guardrails.max_summary_characters'))
            || count($keyPoints) > $this->config->integer('booksmart.guardrails.max_key_points')
            || $longestKeyPoint > $this->config->integer('booksmart.guardrails.max_key_point_characters');

        return $tooLong ? OutputCheck::flag('The Digest is much longer than expected.') : OutputCheck::pass();
    }
}
