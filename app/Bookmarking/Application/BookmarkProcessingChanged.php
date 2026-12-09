<?php

namespace App\Bookmarking\Application;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Broadcast to the Members watching a Workspace: a Bookmark's Processing
 * state changed. The browser listens on the private channel `workspace.{id}`
 * for `.bookmark.processing` and reloads what it shows.
 */
final readonly class BookmarkProcessingChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public function __construct(
        public string $workspaceId,
        public string $bookmarkId,
        public string $state,
        public ?string $failedStep = null,
        public ?string $failureReason = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("workspace.{$this->workspaceId}")];
    }

    /**
     * A queue of its own, so live progress never waits behind long
     * Processing steps (and step workers never run broadcasts).
     */
    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }

    public function broadcastAs(): string
    {
        return 'bookmark.processing';
    }

    /**
     * @return array{id: string, state: string, failedStep: ?string, failureReason: ?string}
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->bookmarkId,
            'state' => $this->state,
            'failedStep' => $this->failedStep,
            'failureReason' => $this->failureReason,
        ];
    }
}
