<?php

namespace App\Enrichment\Read;

use JsonSerializable;

/**
 * Usage summed over a group of AI calls: a month (`2026-12`), a Processing
 * step, or a provider and model. Only the fields naming the group are set.
 */
final readonly class UsageTotal implements JsonSerializable
{
    public int $totalTokens;

    public function __construct(
        public int $calls,
        public int $inputTokens,
        public int $outputTokens,
        public ?string $month = null,
        public ?string $step = null,
        public ?string $provider = null,
        public ?string $model = null,
    ) {
        $this->totalTokens = $inputTokens + $outputTokens;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function jsonSerialize(): array
    {
        $group = array_filter(
            ['month' => $this->month, 'step' => $this->step, 'provider' => $this->provider],
            fn (?string $value) => $value !== null,
        );

        if ($this->provider !== null) {
            $group['model'] = $this->model;
        }

        return [
            ...$group,
            'calls' => $this->calls,
            'inputTokens' => $this->inputTokens,
            'outputTokens' => $this->outputTokens,
            'totalTokens' => $this->totalTokens,
        ];
    }
}
