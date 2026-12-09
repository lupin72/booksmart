<?php

namespace Booksmart\Plugins\Social;

/**
 * The address of one X or Instagram post, recognised among the forms the
 * platforms and their share sheets use, and written the one way oEmbed
 * accepts it.
 */
final readonly class PostAddress
{
    private const array X_HOSTS = ['x.com', 'www.x.com', 'mobile.x.com', 'twitter.com', 'www.twitter.com', 'mobile.twitter.com'];

    private const array INSTAGRAM_HOSTS = ['instagram.com', 'www.instagram.com', 'm.instagram.com'];

    private function __construct(public string $url) {}

    /**
     * `https://x.com/{user}/status/{id}` from any X or Twitter status address
     * (`/i/status/{id}` and `/i/web/status/{id}` included, as data archives
     * write them); null for any other address.
     */
    public static function x(string $url): ?self
    {
        if (! in_array(self::host($url), self::X_HOSTS, true)) {
            return null;
        }

        if (preg_match('#^/(?:i/web|i|([A-Za-z0-9_]{1,15}))/status(?:es)?/(\d{1,20})(?:/|$)#', self::path($url), $matches) !== 1) {
            return null;
        }

        $user = $matches[1] !== '' ? $matches[1] : 'i';

        return new self("https://x.com/{$user}/status/{$matches[2]}");
    }

    /**
     * `https://www.instagram.com/{p|reel|tv}/{code}/` from an Instagram post
     * or reel address (with or without the author's name before it); null
     * for any other address.
     */
    public static function instagram(string $url): ?self
    {
        if (! in_array(self::host($url), self::INSTAGRAM_HOSTS, true)) {
            return null;
        }

        if (preg_match('#^/(?:[A-Za-z0-9_.]{1,30}/)?(p|reels?|tv)/([A-Za-z0-9_-]{5,64})(?:/|$)#', self::path($url), $matches) !== 1) {
            return null;
        }

        $kind = $matches[1] === 'reels' ? 'reel' : $matches[1];

        return new self("https://www.instagram.com/{$kind}/{$matches[2]}/");
    }

    private static function host(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? strtolower((string) parse_url($url, PHP_URL_HOST)) : '';
    }

    private static function path(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH);
    }
}
