<?php

namespace App\Bookmarking\Domain;

/**
 * A step of Processing, named like the state the Bookmark is in while it runs.
 *
 * The order of the steps lives here: each step knows the state it runs in,
 * the state it can start from and the state it leads to.
 */
enum ProcessingStep: string
{
    case Extracting = 'extracting';
    case Enriching = 'enriching';
    case Indexing = 'indexing';

    /**
     * The step Processing starts with (also when a Bookmark is Reprocessed).
     */
    public static function first(): self
    {
        return self::Extracting;
    }

    /**
     * The state the Bookmark is in while this step runs.
     */
    public function state(): ProcessingState
    {
        return match ($this) {
            self::Extracting => ProcessingState::Extracting,
            self::Enriching => ProcessingState::Enriching,
            self::Indexing => ProcessingState::Indexing,
        };
    }

    /**
     * The state that makes this step due, besides its own state (a step whose
     * job was interrupted is due again). Enriching and Indexing are entered
     * as soon as the previous step completes, so they have none.
     */
    public function startsFrom(): ?ProcessingState
    {
        return match ($this) {
            self::Extracting => ProcessingState::Pending,
            self::Enriching, self::Indexing => null,
        };
    }

    /**
     * The state the Bookmark moves to when this step completes.
     */
    public function leadsTo(): ProcessingState
    {
        return match ($this) {
            self::Extracting => ProcessingState::Enriching,
            self::Enriching => ProcessingState::Indexing,
            self::Indexing => ProcessingState::Ready,
        };
    }
}
