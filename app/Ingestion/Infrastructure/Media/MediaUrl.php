<?php

namespace App\Ingestion\Infrastructure\Media;

/**
 * Whether a URL points at a recording: a page on a known video or audio
 * host (or one of its subdomains), or a direct link to a media file.
 */
final class MediaUrl
{
    /**
     * @param  list<string>  $hosts
     * @param  list<string>  $extensions
     */
    public static function isMedia(string $url, array $hosts, array $extensions): bool
    {
        $host = self::host($url);

        if ($host === null) {
            return false;
        }

        foreach ($hosts as $known) {
            $known = strtolower($known);

            if ($host === $known || str_ends_with($host, '.'.$known)) {
                return true;
            }
        }

        return self::isFile($url, $extensions);
    }

    /**
     * @param  list<string>  $extensions
     */
    public static function isFile(string $url, array $extensions): bool
    {
        $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        return $extension !== '' && in_array($extension, array_map(strtolower(...), $extensions), true);
    }

    private static function host(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ($parts['host'] ?? '') === '') {
            return null;
        }

        return strtolower(rtrim($parts['host'], '.'));
    }
}
