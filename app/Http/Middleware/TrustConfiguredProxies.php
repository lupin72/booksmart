<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Trusts the X-Forwarded-* headers of the reverse proxies listed in
 * booksmart.trusted_proxies ("*" or comma-separated addresses), so a
 * self-hosted instance behind an HTTPS proxy builds https links.
 */
final class TrustConfiguredProxies extends TrustProxies
{
    /**
     * @return array<int, string>|string|null
     */
    #[\Override]
    protected function proxies()
    {
        $proxies = config('booksmart.trusted_proxies');

        if (! is_string($proxies) || trim($proxies) === '') {
            return null;
        }

        return trim($proxies) === '*'
            ? '*'
            : array_values(array_filter(array_map(trim(...), explode(',', $proxies))));
    }
}
