<?php

namespace Booksmart\Contracts\Http;

final readonly class FetchedResponse
{
    /**
     * @param  string  $url  the final URL, after redirects
     * @param  array<string, string>  $headers  lower-cased header names
     */
    public function __construct(
        public string $url,
        public int $status,
        public array $headers,
        public string $body,
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
