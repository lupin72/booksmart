<?php

namespace App\Ingestion\Infrastructure\Http;

/**
 * DNS lookups for the guarded HTTP client. DNS is an outside boundary: tests
 * replace it with a fixed table (`Tests\Support\FakeDns`).
 */
interface HostResolver
{
    /**
     * Every IPv4 and IPv6 address the host name resolves to; empty when it does not resolve.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
