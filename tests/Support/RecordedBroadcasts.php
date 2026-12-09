<?php

namespace Tests\Support;

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;

/**
 * A broadcasting driver that keeps what would be sent to the browsers
 * (channel, event name, payload) instead of sending it, so tests observe
 * live updates as a listening browser would get them.
 */
final class RecordedBroadcasts extends Broadcaster
{
    /** @var list<array{channel: string, event: string, payload: array<string, mixed>}> */
    public array $sent = [];

    /**
     * Make it the default broadcaster for the rest of the test.
     */
    public static function record(): self
    {
        $recorder = new self;

        app(BroadcastManager::class)->extend('recording', fn () => $recorder);
        config(['broadcasting.default' => 'recording', 'broadcasting.connections.recording' => ['driver' => 'recording']]);
        app(BroadcastManager::class)->purge('recording');

        return $recorder;
    }

    /**
     * @param  array<mixed>  $channels
     * @param  string  $event
     * @param  array<string, mixed>  $payload
     */
    public function broadcast(array $channels, $event, array $payload = []): void
    {
        unset($payload['socket']);

        foreach ($this->formatChannels($channels) as $channel) {
            $this->sent[] = ['channel' => $channel, 'event' => $event, 'payload' => $payload];
        }
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     */
    public function auth($request): mixed
    {
        return null;
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     */
    public function validAuthenticationResponse($request, $result): mixed
    {
        return null;
    }
}
