<?php

namespace Booksmart\Contracts\Guardrails;

/**
 * A Digest as the AI model wrote it, before it is accepted: its structured
 * output (`summary`, `key_points`, `suggested_tags`, `content_type`,
 * `estimated_minutes`, and any Custom Fields), not yet validated.
 */
final readonly class DigestDraft
{
    /**
     * @param  array<mixed>  $output
     */
    public function __construct(public array $output) {}

    /**
     * Every piece of text in the Digest, in order (summary, key points, tags, Custom Fields...).
     *
     * @return list<string>
     */
    public function texts(): array
    {
        $texts = [];
        $output = $this->output;

        array_walk_recursive($output, function (mixed $value) use (&$texts): void {
            if (is_string($value) && trim($value) !== '') {
                $texts[] = $value;
            }
        });

        return $texts;
    }
}
