<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Events\ReadyBookmark;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * The Plugin's copy of a ReadyBookmark, as stored in its own table (JSON),
 * and the edits later events make to it.
 */
final class StoredBookmark
{
    public static function encode(ReadyBookmark $bookmark): string
    {
        return (string) json_encode([
            'url' => $bookmark->url,
            'title' => $bookmark->title,
            'contentType' => $bookmark->contentType->value,
            'capturedAt' => $bookmark->capturedAt->format(DateTimeInterface::ATOM),
            'tags' => $bookmark->tags,
            'note' => $bookmark->note,
            'summary' => $bookmark->summary,
            'keyPoints' => $bookmark->keyPoints,
            'estimatedMinutes' => $bookmark->estimatedMinutes,
            'customFields' => $bookmark->customFields,
            'author' => $bookmark->author,
            'publishedAt' => $bookmark->publishedAt?->format(DateTimeInterface::ATOM),
            'language' => $bookmark->language,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function decode(string $json): ReadyBookmark
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $data = is_array($data) ? $data : [];

        return new ReadyBookmark(
            url: self::string($data['url'] ?? null) ?? '',
            title: self::string($data['title'] ?? null) ?? '',
            contentType: ContentType::tryFrom(self::string($data['contentType'] ?? null) ?? '') ?? ContentType::Article,
            capturedAt: self::date($data['capturedAt'] ?? null) ?? new DateTimeImmutable,
            tags: self::strings($data['tags'] ?? null),
            note: self::string($data['note'] ?? null),
            summary: self::string($data['summary'] ?? null),
            keyPoints: self::strings($data['keyPoints'] ?? null),
            estimatedMinutes: is_int($data['estimatedMinutes'] ?? null) ? $data['estimatedMinutes'] : null,
            customFields: self::customFields($data['customFields'] ?? null),
            author: self::string($data['author'] ?? null),
            publishedAt: self::date($data['publishedAt'] ?? null),
            language: self::string($data['language'] ?? null),
        );
    }

    /**
     * @param  list<string>|null  $tags  null keeps the tags
     * @param  bool  $editNote  whether $note replaces the Note
     */
    public static function edit(ReadyBookmark $bookmark, ?array $tags = null, bool $editNote = false, ?string $note = null): ReadyBookmark
    {
        return new ReadyBookmark(
            url: $bookmark->url,
            title: $bookmark->title,
            contentType: $bookmark->contentType,
            capturedAt: $bookmark->capturedAt,
            tags: $tags ?? $bookmark->tags,
            note: $editNote ? $note : $bookmark->note,
            summary: $bookmark->summary,
            keyPoints: $bookmark->keyPoints,
            estimatedMinutes: $bookmark->estimatedMinutes,
            customFields: $bookmark->customFields,
            author: $bookmark->author,
            publishedAt: $bookmark->publishedAt,
            language: $bookmark->language,
        );
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) ? (DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) ?: null) : null;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    /**
     * @return list<array{name: string, type: string, value: string|list<string>}>
     */
    private static function customFields(mixed $value): array
    {
        $fields = [];

        foreach (is_array($value) ? $value : [] as $field) {
            if (! is_array($field) || ! is_string($field['name'] ?? null) || ! is_string($field['type'] ?? null)) {
                continue;
            }

            $fields[] = [
                'name' => $field['name'],
                'type' => $field['type'],
                'value' => is_array($field['value'] ?? null) ? self::strings($field['value']) : (self::string($field['value'] ?? null) ?? ''),
            ];
        }

        return $fields;
    }
}
