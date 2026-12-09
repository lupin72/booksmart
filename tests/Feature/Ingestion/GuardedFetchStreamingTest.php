<?php

use App\Ingestion\Infrastructure\Http\HostResolver;
use App\Ingestion\Infrastructure\Http\SsrfGuardedHttpClient;
use Booksmart\Contracts\Http\ResponseTooLarge;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Process;

/*
| The guarded client against a real HTTP server on this machine, not a
| faked one: faked responses come whole, so they cannot show whether the
| client stops reading a response the moment it goes over the limit.
| The server is local, so the test client refuses no network.
*/

/**
 * Wait until something listens on the port.
 */
function waitForServer(int $port): void
{
    $deadline = microtime(true) + 5;

    while (microtime(true) < $deadline) {
        $socket = @fsockopen('127.0.0.1', $port, timeout: 0.2);

        if ($socket !== false) {
            fclose($socket);

            return;
        }

        usleep(50_000);
    }

    throw new RuntimeException("Nothing listens on port {$port}.");
}

/**
 * The guarded client with a 100 KB limit, reaching this machine.
 */
function localGuardedClient(): SsrfGuardedHttpClient
{
    return new SsrfGuardedHttpClient(
        new Factory,
        new class implements HostResolver
        {
            public function resolve(string $host): array
            {
                return ['127.0.0.1'];
            }
        },
        ['max_bytes' => 100 * 1024, 'timeout' => 20, 'connect_timeout' => 5, 'max_redirects' => 5, 'user_agent' => 'Booksmart test'],
        refusedNetworks: [],
    );
}

beforeEach(function () {
    $this->port = 8091;
    $this->server = Process::path(base_path())->forever()->start(['php', '-S', "127.0.0.1:{$this->port}", 'tests/Fixtures/servers/endless-page.php']);
    waitForServer($this->port);
});

afterEach(function () {
    $this->server->stop(1);
});

test('a response under the limit is read whole', function () {
    $response = localGuardedClient()->get("http://localhost:{$this->port}/page?size=small");

    expect($response->status)->toBe(200)
        ->and($response->body)->toBe('<html><body><p>A small page, read whole.</p></body></html>');
});

test('a response without Content-Length is refused as soon as it goes over the limit, not once downloaded', function () {
    $client = localGuardedClient();
    $port = $this->port;

    $started = microtime(true);

    expect(fn () => $client->get("http://localhost:{$port}/page"))
        ->toThrow(ResponseTooLarge::class, 'The page is larger than the 100 KB limit.');

    // The whole page takes about four seconds to send.
    expect(microtime(true) - $started)->toBeLessThan(2.0);
});
