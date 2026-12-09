<?php

namespace App\Enrichment\Infrastructure\Ai;

use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

/**
 * Summarises one part of over-long Content, as plain text. Like DigestAgent
 * it has no tools (ADR-0009).
 */
#[MaxTokens(1024)]
#[Temperature(0.2)]
#[Timeout(120)]
final class PartSummaryAgent implements Agent
{
    use Promptable;

    public function __construct(private readonly string $instructions) {}

    public function instructions(): string
    {
        return $this->instructions;
    }
}
