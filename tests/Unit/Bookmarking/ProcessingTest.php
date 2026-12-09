<?php

use App\Bookmarking\Domain\InvalidProcessingTransition;
use App\Bookmarking\Domain\Processing;
use App\Bookmarking\Domain\ProcessingState;
use App\Bookmarking\Domain\ProcessingStep;

test('a captured Bookmark is Pending and due for Extraction only', function () {
    $processing = Processing::pending();

    expect($processing->state)->toBe(ProcessingState::Pending)
        ->and($processing->isDue(ProcessingStep::Extracting))->toBeTrue()
        ->and($processing->isDue(ProcessingStep::Enriching))->toBeFalse();
});

test('Processing goes Pending, Extracting, Enriching, Indexing, Ready', function () {
    $processing = Processing::pending()->start(ProcessingStep::Extracting);
    expect($processing->state)->toBe(ProcessingState::Extracting);

    $processing = $processing->complete(ProcessingStep::Extracting);
    expect($processing->state)->toBe(ProcessingState::Enriching)
        ->and($processing->isDue(ProcessingStep::Enriching))->toBeTrue()
        ->and($processing->isDue(ProcessingStep::Extracting))->toBeFalse();

    $processing = $processing->start(ProcessingStep::Enriching)->complete(ProcessingStep::Enriching);
    expect($processing->state)->toBe(ProcessingState::Indexing)
        ->and($processing->isDue(ProcessingStep::Indexing))->toBeTrue()
        ->and($processing->isDue(ProcessingStep::Enriching))->toBeFalse();

    $processing = $processing->start(ProcessingStep::Indexing)->complete(ProcessingStep::Indexing);
    expect($processing->state)->toBe(ProcessingState::Ready)
        ->and($processing->isDue(ProcessingStep::Extracting))->toBeFalse()
        ->and($processing->isDue(ProcessingStep::Enriching))->toBeFalse()
        ->and($processing->isDue(ProcessingStep::Indexing))->toBeFalse();
});

test('a step that was interrupted can start again', function () {
    $processing = Processing::pending()->start(ProcessingStep::Extracting);

    expect($processing->isDue(ProcessingStep::Extracting))->toBeTrue()
        ->and($processing->start(ProcessingStep::Extracting)->state)->toBe(ProcessingState::Extracting);
});

test('a running step can fail with the step and reason recorded', function () {
    $processing = Processing::pending()
        ->start(ProcessingStep::Extracting)
        ->fail(ProcessingStep::Extracting, 'The address is private.');

    expect($processing->state)->toBe(ProcessingState::Failed)
        ->and($processing->failedStep)->toBe(ProcessingStep::Extracting)
        ->and($processing->failureReason)->toBe('The address is private.')
        ->and($processing->isDue(ProcessingStep::Extracting))->toBeFalse()
        ->and($processing->isDue(ProcessingStep::Enriching))->toBeFalse();
});

test('Enrichment can fail once Extraction has completed', function () {
    $processing = Processing::pending()
        ->start(ProcessingStep::Extracting)
        ->complete(ProcessingStep::Extracting)
        ->fail(ProcessingStep::Enriching, 'The provider is unavailable.');

    expect($processing->state)->toBe(ProcessingState::Failed)
        ->and($processing->failedStep)->toBe(ProcessingStep::Enriching);
});

test('steps cannot run out of order', function () {
    $ready = Processing::pending()
        ->start(ProcessingStep::Extracting)->complete(ProcessingStep::Extracting)
        ->start(ProcessingStep::Enriching)->complete(ProcessingStep::Enriching)
        ->start(ProcessingStep::Indexing)->complete(ProcessingStep::Indexing);
    $failed = Processing::pending()->start(ProcessingStep::Extracting)->fail(ProcessingStep::Extracting, 'reason');

    expect(fn () => Processing::pending()->start(ProcessingStep::Enriching))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => Processing::pending()->complete(ProcessingStep::Extracting))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => Processing::pending()->start(ProcessingStep::Extracting)->complete(ProcessingStep::Enriching))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => Processing::pending()->start(ProcessingStep::Indexing))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => Processing::pending()->fail(ProcessingStep::Enriching, 'reason'))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => $ready->start(ProcessingStep::Extracting))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => $failed->complete(ProcessingStep::Extracting))->toThrow(InvalidProcessingTransition::class);
});

test('a failure needs a reason', function () {
    Processing::pending()->start(ProcessingStep::Extracting)->fail(ProcessingStep::Extracting, ' ');
})->throws(InvalidArgumentException::class);

test('Retry makes only the failed step due again, from Pending (it waits for a Processing slot)', function () {
    $failedExtraction = Processing::pending()->start(ProcessingStep::Extracting)->fail(ProcessingStep::Extracting, 'reason')->retry();
    $failedEnrichment = Processing::pending()
        ->start(ProcessingStep::Extracting)->complete(ProcessingStep::Extracting)
        ->fail(ProcessingStep::Enriching, 'reason')
        ->retry();

    expect($failedExtraction->state)->toBe(ProcessingState::Pending)
        ->and($failedExtraction->failedStep)->toBeNull()
        ->and($failedExtraction->failureReason)->toBeNull()
        ->and($failedExtraction->isDue(ProcessingStep::Extracting))->toBeTrue()
        ->and($failedEnrichment->state)->toBe(ProcessingState::Pending)
        ->and($failedEnrichment->isDue(ProcessingStep::Enriching))->toBeTrue()
        ->and($failedEnrichment->isDue(ProcessingStep::Extracting))->toBeFalse()
        ->and($failedEnrichment->start(ProcessingStep::Enriching)->state)->toBe(ProcessingState::Enriching);
});

test('Indexing can fail and be retried without Enriching again', function () {
    $processing = Processing::pending()
        ->start(ProcessingStep::Extracting)->complete(ProcessingStep::Extracting)
        ->start(ProcessingStep::Enriching)->complete(ProcessingStep::Enriching)
        ->start(ProcessingStep::Indexing)
        ->fail(ProcessingStep::Indexing, 'The embedding provider is unavailable.');

    expect($processing->state)->toBe(ProcessingState::Failed)
        ->and($processing->failedStep)->toBe(ProcessingStep::Indexing);

    $retried = $processing->retry();

    expect($retried->state)->toBe(ProcessingState::Pending)
        ->and($retried->isDue(ProcessingStep::Indexing))->toBeTrue()
        ->and($retried->isDue(ProcessingStep::Enriching))->toBeFalse();
});

test('only a Failed Bookmark can be retried', function () {
    Processing::pending()->start(ProcessingStep::Extracting)->retry();
})->throws(InvalidProcessingTransition::class);

test('Reprocess restarts a Ready or Failed Bookmark at Extraction', function () {
    $ready = Processing::pending()
        ->start(ProcessingStep::Extracting)->complete(ProcessingStep::Extracting)
        ->start(ProcessingStep::Enriching)->complete(ProcessingStep::Enriching)
        ->start(ProcessingStep::Indexing)->complete(ProcessingStep::Indexing);
    $failed = Processing::pending()
        ->start(ProcessingStep::Extracting)->complete(ProcessingStep::Extracting)
        ->fail(ProcessingStep::Enriching, 'reason');

    foreach ([$ready->reprocess(), $failed->reprocess()] as $processing) {
        expect($processing->state)->toBe(ProcessingState::Pending)
            ->and($processing->failedStep)->toBeNull()
            ->and($processing->isDue(ProcessingStep::Extracting))->toBeTrue()
            ->and($processing->isDue(ProcessingStep::Enriching))->toBeFalse();
    }
});

test('a Bookmark that is still being processed cannot be Reprocessed', function (Processing $running) {
    $running->reprocess();
})->with([
    'pending' => fn () => Processing::pending(),
    'extracting' => fn () => Processing::pending()->start(ProcessingStep::Extracting),
    'enriching' => fn () => Processing::pending()->start(ProcessingStep::Extracting)->complete(ProcessingStep::Extracting),
    'indexing' => fn () => Processing::pending()->start(ProcessingStep::Extracting)->complete(ProcessingStep::Extracting)
        ->start(ProcessingStep::Enriching)->complete(ProcessingStep::Enriching),
])->throws(InvalidProcessingTransition::class);
