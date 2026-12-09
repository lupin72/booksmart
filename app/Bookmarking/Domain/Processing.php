<?php

namespace App\Bookmarking\Domain;

use InvalidArgumentException;

/**
 * The Processing state machine of a Bookmark:
 * Pending → Extracting → Enriching → Indexing → Ready, or Failed(step, reason) from the
 * step that was running. Immutable: every transition returns a new value.
 */
final readonly class Processing
{
    private function __construct(
        public ProcessingState $state,
        public ?ProcessingStep $failedStep = null,
        public ?string $failureReason = null,
    ) {}

    public static function pending(): self
    {
        return new self(ProcessingState::Pending);
    }

    /**
     * Rebuild from storage. Only repositories call this.
     */
    public static function reconstitute(ProcessingState $state, ?ProcessingStep $failedStep, ?string $failureReason): self
    {
        return new self($state, $failedStep, $failureReason);
    }

    /**
     * Whether the step should run now. A step job that finds its step is not
     * due does nothing, which makes step jobs idempotent.
     */
    public function isDue(ProcessingStep $step): bool
    {
        return $this->state === $step->state() || $this->state === $step->startsFrom();
    }

    public function start(ProcessingStep $step): self
    {
        if (! $this->isDue($step)) {
            throw InvalidProcessingTransition::cannot('start', $step, $this->state);
        }

        return new self($step->state());
    }

    public function complete(ProcessingStep $step): self
    {
        if ($this->state !== $step->state()) {
            throw InvalidProcessingTransition::cannot('complete', $step, $this->state);
        }

        return new self($step->leadsTo());
    }

    public function fail(ProcessingStep $step, string $reason): self
    {
        if ($this->state !== $step->state() && $this->state !== $step->startsFrom()) {
            throw InvalidProcessingTransition::cannot('fail', $step, $this->state);
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException('A failed step needs a reason.');
        }

        return new self(ProcessingState::Failed, $step, $reason);
    }

    /**
     * Retry: a Failed Bookmark goes back into the state of the step that
     * failed, so that step (and only that step) is due again. The results of
     * the earlier steps are kept.
     */
    public function retry(): self
    {
        if ($this->state !== ProcessingState::Failed || $this->failedStep === null) {
            throw InvalidProcessingTransition::cannotFrom('retry', $this->state);
        }

        return new self($this->failedStep->state());
    }

    /**
     * Reprocess: a Ready or Failed Bookmark starts Processing again from
     * Extraction. A Bookmark that is still being processed cannot.
     */
    public function reprocess(): self
    {
        if ($this->state !== ProcessingState::Ready && $this->state !== ProcessingState::Failed) {
            throw InvalidProcessingTransition::cannotFrom('reprocess', $this->state);
        }

        return self::pending();
    }
}
