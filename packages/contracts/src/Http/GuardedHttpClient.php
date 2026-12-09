<?php

namespace Booksmart\Contracts\Http;

/**
 * The only way Booksmart and its Plugins fetch a URL given by a user.
 *
 * Refuses non-http(s) URLs and hosts that resolve to private, loopback,
 * link-local or cloud-metadata addresses, checked after DNS resolution and on
 * every redirect hop; caps the number of redirects, the response size and
 * the time spent.
 */
interface GuardedHttpClient
{
    /**
     * GET the URL, following redirects.
     *
     * @param  ?int  $maxBytes  response size limit; null uses the installation's default
     *
     * @throws FetchFailed when the fetch is refused, too large, too slow, or answers with an error status
     */
    public function get(string $url, ?int $maxBytes = null): FetchedResponse;

    /**
     * The address the URL redirects to in the end (itself when it does not
     * redirect), found without downloading the page.
     *
     * @throws FetchFailed when a hop is refused or the server cannot be reached
     */
    public function finalUrl(string $url): string;
}
