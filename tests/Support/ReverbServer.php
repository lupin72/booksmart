<?php

namespace Tests\Support;

use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * A real Reverb server for browser tests of live updates: started on a local
 * port, with broadcasting configured to send to it and pages told to listen
 * to it. Stop it at the end of the test.
 */
final class ReverbServer
{
    private const string KEY = 'browser-test-key';

    private const string SECRET = 'browser-test-secret';

    private const string APP_ID = 'browser-test';

    private function __construct(private readonly InvokedProcess $process, public readonly int $port) {}

    public static function start(?int $port = null): self
    {
        $port ??= self::freePort();

        $process = Process::path(base_path())
            ->forever()
            ->env([
                'REVERB_APP_KEY' => self::KEY,
                'REVERB_APP_SECRET' => self::SECRET,
                'REVERB_APP_ID' => self::APP_ID,
            ])
            ->start(['php', 'artisan', 'reverb:start', '--host=127.0.0.1', "--port={$port}"]);

        $server = new self($process, $port);
        $server->waitUntilListening();
        $server->configureBroadcasting();

        return $server;
    }

    /**
     * Whether a browser has subscribed to the channel (e.g. "private-workspace.{id}").
     */
    public function isOccupied(string $channel): bool
    {
        /** @var PusherBroadcaster $broadcaster */
        $broadcaster = app(BroadcastManager::class)->connection('reverb');
        $info = $broadcaster->getPusher()->getChannelInfo($channel);

        return (bool) ($info->occupied ?? false);
    }

    public function stop(): void
    {
        // SIGTERM, then SIGKILL if it has not exited after a few seconds.
        $this->process->stop(3);
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new RuntimeException('No free port for Reverb.');
        }

        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private function waitUntilListening(): void
    {
        for ($attempt = 0; $attempt < 300; $attempt++) {
            $socket = @fsockopen('127.0.0.1', $this->port, $errno, $error, 0.1);

            if ($socket !== false) {
                fclose($socket);

                return;
            }

            if (! $this->process->running()) {
                throw new RuntimeException('Reverb did not start: '.$this->process->latestErrorOutput().$this->process->latestOutput());
            }

            usleep(100_000);
        }

        $output = $this->process->latestErrorOutput().$this->process->latestOutput();
        $this->stop();

        throw new RuntimeException("Reverb is not listening on port {$this->port}: {$output}");
    }

    private function configureBroadcasting(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => self::KEY,
            'broadcasting.connections.reverb.secret' => self::SECRET,
            'broadcasting.connections.reverb.app_id' => self::APP_ID,
            'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => $this->port, 'scheme' => 'http', 'useTLS' => false],
            'broadcasting.connections.reverb.browser' => ['host' => '127.0.0.1', 'port' => $this->port, 'scheme' => 'http'],
        ]);
        app(BroadcastManager::class)->purge('reverb');

        // Channels are registered on the driver that was the default at boot.
        require base_path('routes/channels.php');
    }
}
