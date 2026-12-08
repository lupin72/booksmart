<?php

namespace Tests\Support;

use App\Ingestion\Infrastructure\Http\HostResolver;

/**
 * DNS is an outside boundary like HTTP: tests never resolve real names.
 * Every host resolves to a public address unless `point()` says otherwise.
 *
 *     FakeDns::point('internal.example', '10.0.0.5');
 */
final class FakeDns implements HostResolver
{
    /** A public address outside every reserved and documentation range. */
    public const string PUBLIC_ADDRESS = '93.184.215.14';

    /** @var array<string, list<string>> */
    private array $table = [];

    public static function install(): self
    {
        $dns = new self;
        app()->instance(HostResolver::class, $dns);

        return $dns;
    }

    public static function point(string $host, string ...$addresses): void
    {
        $dns = app(HostResolver::class);

        assert($dns instanceof self, 'FakeDns is not installed.');

        $dns->table[strtolower($host)] = array_values($addresses);
    }

    public function resolve(string $host): array
    {
        return $this->table[strtolower($host)] ?? [self::PUBLIC_ADDRESS];
    }
}
