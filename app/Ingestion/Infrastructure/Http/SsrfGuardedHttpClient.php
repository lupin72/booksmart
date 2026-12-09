<?php

namespace App\Ingestion\Infrastructure\Http;

use Booksmart\Contracts\Http\FetchedResponse;
use Booksmart\Contracts\Http\FetchFailed;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Http\ResponseTooLarge;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * The guarded HTTP client (story 68): every hop of every fetch is checked
 * after DNS resolution, and the connection is pinned to the checked address
 * so a second DNS answer cannot point it somewhere else (DNS rebinding).
 */
final readonly class SsrfGuardedHttpClient implements GuardedHttpClient
{
    /**
     * @param  array{max_bytes: int, timeout: int, connect_timeout: int, max_redirects: int, user_agent: string}  $limits
     * @param  list<string>  $refusedNetworks  address ranges never fetched: private, loopback, link-local and cloud metadata (only tests of the transport itself pass none)
     */
    public function __construct(
        private Http $http,
        private HostResolver $resolver,
        private array $limits,
        private array $refusedNetworks = IpUtils::PRIVATE_SUBNETS,
    ) {}

    public function get(string $url, ?int $maxBytes = null): FetchedResponse
    {
        $maxBytes ??= $this->limits['max_bytes'];
        [$url, $response] = $this->follow('GET', $url, $maxBytes);

        if ($response->failed()) {
            throw new FetchFailed("The page answered with HTTP status {$response->status()}.");
        }

        $headers = [];

        foreach ($response->toPsrResponse()->getHeaders() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', $values);
        }

        return new FetchedResponse($url, $response->status(), $headers, $this->readLimited($response, $maxBytes));
    }

    public function finalUrl(string $url): string
    {
        return $this->follow('HEAD', $url, $this->limits['max_bytes'])[0];
    }

    /**
     * @return array{string, Response} the final URL and its response
     */
    private function follow(string $method, string $url, int $maxBytes): array
    {
        for ($hop = 0; $hop <= $this->limits['max_redirects']; $hop++) {
            $response = $this->send($method, $url, $maxBytes);

            $location = $response->header('Location');

            if (! $response->redirect() || $location === '') {
                return [$url, $response];
            }

            $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));
        }

        throw new FetchFailed("The page redirected more than {$this->limits['max_redirects']} times.");
    }

    /**
     * @throws ResponseTooLarge as soon as the body goes over $maxBytes, whether announced or not
     */
    private function send(string $method, string $url, int $maxBytes): Response
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''), '[]');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new FetchFailed('Only http and https addresses can be fetched.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new FetchFailed('Addresses with credentials cannot be fetched.');
        }

        $address = $this->publicAddressOf($host);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $pinned = str_contains($address, ':') ? "[{$address}]" : $address;
        $body = new CappedBody($maxBytes);

        try {
            // Always cURL: with "stream" Guzzle would pick its stream handler,
            // which cannot pin the resolved address (CURLOPT_RESOLVE).
            return $this->http
                ->setHandler(new CurlHandler)
                ->withoutRedirecting()
                ->timeout($this->limits['timeout'])
                ->connectTimeout($this->limits['connect_timeout'])
                ->withUserAgent($this->limits['user_agent'])
                ->withOptions([
                    // cURL buffers the whole body before handing it over, so it
                    // writes to a sink that cuts the transfer at the limit.
                    'sink' => $body,
                    'read_timeout' => $this->limits['timeout'],
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinned}"]],
                ])
                ->send($method, $url);
        } catch (Throwable $e) {
            if ($body->overflowed()) {
                throw self::tooLarge($maxBytes);
            }

            if ($e instanceof ConnectionException) {
                throw new FetchFailed('The page could not be reached in time.');
            }

            throw $e;
        }
    }

    /**
     * The address to connect to, once every address of the host is known to be public.
     */
    private function publicAddressOf(string $host): string
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new FetchFailed("The host {$host} could not be found.");
        }

        foreach ($addresses as $address) {
            if (IpUtils::checkIp($address, $this->refusedNetworks)) {
                throw new FetchFailed("The host {$host} points to a private or reserved network address, which Booksmart does not fetch.");
            }
        }

        return $addresses[0];
    }

    private function readLimited(Response $response, int $maxBytes): string
    {
        $tooLarge = self::tooLarge($maxBytes);

        if ((int) $response->header('Content-Length') > $maxBytes) {
            throw $tooLarge;
        }

        $stream = $response->toPsrResponse()->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $body = '';
        $deadline = microtime(true) + $this->limits['timeout'];

        while (! $stream->eof()) {
            $body .= $stream->read(65536);

            if (strlen($body) > $maxBytes) {
                throw $tooLarge;
            }

            if (microtime(true) > $deadline) {
                throw new FetchFailed('The page took too long to download.');
            }
        }

        return $body;
    }

    private static function tooLarge(int $maxBytes): ResponseTooLarge
    {
        return new ResponseTooLarge('The page is larger than the '.Number::fileSize($maxBytes).' limit.', $maxBytes);
    }
}
