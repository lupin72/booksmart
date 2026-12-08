<?php

namespace App\Enrichment\Infrastructure\Ai;

use Booksmart\Contracts\ContentType;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/**
 * Writes a Digest as structured output. It deliberately implements no
 * HasTools: Enrichment runs with no tools, so an injection hidden in the
 * Content can at worst produce a wrong Digest (ADR-0009).
 */
#[MaxTokens(2048)]
#[Temperature(0.2)]
#[Timeout(120)]
final class DigestAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(private readonly string $instructions) {}

    public function instructions(): string
    {
        return $this->instructions;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'summary' => $schema->string()->description('2-3 sentences on what the Content is about.')->required(),
            'key_points' => $schema->array()->items($schema->string())->description('Short, concrete takeaways.')->required(),
            'suggested_tags' => $schema->array()->items($schema->string())->min(3)->max(7)->description('Short lowercase tags.')->required(),
            'content_type' => $schema->string()->enum(array_column(ContentType::cases(), 'value'))->required(),
            'estimated_minutes' => $schema->integer()->min(1)->description('Estimated reading or listening time in minutes.')->required(),
        ];
    }
}
