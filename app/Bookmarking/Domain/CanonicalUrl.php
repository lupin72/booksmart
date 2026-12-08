<?php

namespace App\Bookmarking\Domain;

/**
 * The normalised form of a URL that decides whether two Captures are the same
 * Bookmark; unique within a Workspace.
 *
 * Normalisation lowercases scheme and host, drops the default port, the
 * fragment and tracking parameters, and sorts what is left of the query.
 * Following a redirect to the page's real address happens at Capture time,
 * before the Canonical URL is built from the final address.
 */
final readonly class CanonicalUrl
{
    /**
     * Query parameters that only track where a click came from.
     */
    private const array TRACKING_PARAMETERS = [
        'fbclid', 'gclid', 'dclid', 'gbraid', 'wbraid', 'msclkid', 'yclid', 'twclid', 'igshid', 'mc_cid', 'mc_eid',
        '_hsenc', '_hsmi', 'ref_src', 'spm', 'si', 'mkt_tok', 'oly_anon_id', 'oly_enc_id', 'vero_id', '__s',
    ];

    private function __construct(public string $value) {}

    /**
     * @throws InvalidUrl when the URL is malformed or not an absolute http(s) URL
     */
    public static function fromString(string $url): self
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            throw InvalidUrl::because($url, 'it is not an absolute URL');
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw InvalidUrl::because($url, 'only http and https URLs are supported');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw InvalidUrl::because($url, 'URLs with credentials are not supported');
        }

        $host = strtolower($parts['host']);

        if (preg_match('/[\s<>"]/', $host) === 1) {
            throw InvalidUrl::because($url, 'the host is malformed');
        }

        $port = $parts['port'] ?? null;
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $authority = $port === null || $port === $defaultPort ? $host : "{$host}:{$port}";

        $path = $parts['path'] ?? '';
        $query = self::withoutTracking($parts['query'] ?? '');

        return new self("{$scheme}://{$authority}".($path === '' ? '/' : $path).($query === '' ? '' : "?{$query}"));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function withoutTracking(string $query): string
    {
        $kept = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }

            $name = strtolower(urldecode(explode('=', $pair, 2)[0]));

            if (str_starts_with($name, 'utm_') || in_array($name, self::TRACKING_PARAMETERS, true)) {
                continue;
            }

            $kept[] = $pair;
        }

        sort($kept, SORT_STRING);

        return implode('&', $kept);
    }
}
