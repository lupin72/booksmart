<?php

namespace App\Enrichment\Domain;

use Booksmart\Contracts\ContentType;
use InvalidArgumentException;

/**
 * The result of Enrichment: summary, key points, Suggested Tags, Content
 * Type and estimated time (always present), plus the Custom Fields of the
 * Template that produced it, in the Workspace Language.
 */
final readonly class Digest
{
    /**
     * @param  list<string>  $keyPoints
     * @param  list<string>  $suggestedTags
     * @param  list<array{name: string, type: string, value: string|list<string>}>  $customFields
     */
    private function __construct(
        public string $summary,
        public array $keyPoints,
        public array $suggestedTags,
        public ContentType $contentType,
        public int $estimatedMinutes,
        public array $customFields = [],
    ) {}

    /**
     * A Custom Field missing from the output is kept empty; the fixed fields are required.
     *
     * @param  array<mixed>  $output  the model's structured output
     * @param  list<CustomField>  $customFields  the Custom Fields of the Template used
     *
     * @throws InvalidArgumentException when the output does not have the Digest's shape
     */
    public static function fromModelOutput(array $output, array $customFields = []): self
    {
        $summary = $output['summary'] ?? null;
        $contentType = is_string($output['content_type'] ?? null) ? ContentType::tryFrom($output['content_type']) : null;
        $minutes = $output['estimated_minutes'] ?? null;

        if (! is_string($summary) || trim($summary) === '' || $contentType === null || ! is_numeric($minutes)) {
            throw new InvalidArgumentException('The model output is not a Digest.');
        }

        return new self(
            summary: trim($summary),
            keyPoints: self::strings($output['key_points'] ?? null),
            suggestedTags: self::strings($output['suggested_tags'] ?? null),
            contentType: $contentType,
            estimatedMinutes: max(1, (int) $minutes),
            customFields: self::customFields($output['custom_fields'] ?? [], $customFields),
        );
    }

    /**
     * The same Digest with a known reading or listening time (e.g. the
     * length of a recording) instead of the model's estimate.
     */
    public function withEstimatedMinutes(int $minutes): self
    {
        return new self($this->summary, $this->keyPoints, $this->suggestedTags, $this->contentType, max(1, $minutes), $this->customFields);
    }

    /**
     * @param  list<CustomField>  $fields
     * @return list<array{name: string, type: string, value: string|list<string>}>
     */
    private static function customFields(mixed $values, array $fields): array
    {
        if (! is_array($values)) {
            throw new InvalidArgumentException('The model output is not a Digest.');
        }

        return array_map(function (CustomField $field) use ($values) {
            $value = $values[$field->key] ?? null;

            return [
                'name' => $field->name,
                'type' => $field->type->value,
                'value' => match ($field->type) {
                    CustomFieldType::Text => is_string($value) ? trim($value) : ($value === null ? '' : throw new InvalidArgumentException('The model output is not a Digest.')),
                    CustomFieldType::List => self::strings($value ?? []),
                },
            ];
        }, $fields);
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('The model output is not a Digest.');
        }

        return array_values(array_filter(array_map(
            fn (mixed $item) => is_string($item) ? trim($item) : '',
            $value,
        ), fn (string $item) => $item !== ''));
    }
}
