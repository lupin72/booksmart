<?php

namespace App\Ingestion\Infrastructure\Media;

use DateTimeImmutable;

/**
 * What yt-dlp knows about a recording before downloading it.
 */
final readonly class Recording
{
    public function __construct(
        public string $title,
        public ?string $channel,
        public ?int $durationSeconds,
        public ?string $thumbnailUrl,
        public ?DateTimeImmutable $publishedOn,
        public ?string $language,
        public bool $isLive = false,
    ) {}

    /**
     * @param  array<mixed>  $info  yt-dlp's --dump-single-json output
     */
    public static function fromYtDlp(array $info): self
    {
        $date = is_string($info['upload_date'] ?? null) ? DateTimeImmutable::createFromFormat('!Ymd', $info['upload_date']) : false;
        $language = is_string($info['language'] ?? null) && preg_match('/^([a-z]{2,3})\b/i', $info['language'], $matches) === 1
            ? strtolower($matches[1])
            : null;
        $thumbnail = self::string($info['thumbnail'] ?? null);

        return new self(
            title: self::string($info['title'] ?? null) ?? self::string($info['fulltitle'] ?? null) ?? '',
            channel: self::string($info['channel'] ?? null) ?? self::string($info['uploader'] ?? null),
            durationSeconds: is_numeric($info['duration'] ?? null) ? (int) ceil((float) $info['duration']) : null,
            thumbnailUrl: $thumbnail !== null && preg_match('#^https?://#i', $thumbnail) === 1 ? $thumbnail : null,
            publishedOn: $date === false ? null : $date,
            language: $language,
            isLive: ($info['is_live'] ?? false) === true || ($info['live_status'] ?? null) === 'is_live',
        );
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
