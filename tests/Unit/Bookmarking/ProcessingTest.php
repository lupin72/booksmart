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

test('Processing goes Pending, Extracting, Enriching, Ready', function () {
    $processing = Processing::pending()->start(ProcessingStep::Extracting);
    expect($processing->state)->toBe(ProcessingState::Extracting);

    $processing = $processing->complete(ProcessingStep::Extracting);
    expect($processing->state)->toBe(ProcessingState::Enriching)
        ->and($processing->isDue(ProcessingStep::Enriching))->toBeTrue()
        ->and($processing->isDue(ProcessingStep::Extracting))->toBeFalse();

    $processing = $processing->start(ProcessingStep::Enriching)->complete(ProcessingStep::Enriching);
    expect($processing->state)->toBe(ProcessingState::Ready)
        ->and($processing->isDue(ProcessingStep::Extracting))->toBeFalse()
        ->and($processing->isDue(ProcessingStep::Enriching))->toBeFalse();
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
        ->start(ProcessingStep::Enriching)->complete(ProcessingStep::Enriching);
    $failed = Processing::pending()->start(ProcessingStep::Extracting)->fail(ProcessingStep::Extracting, 'reason');

    expect(fn () => Processing::pending()->start(ProcessingStep::Enriching))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => Processing::pending()->complete(ProcessingStep::Extracting))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => Processing::pending()->start(ProcessingStep::Extracting)->complete(ProcessingStep::Enriching))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => Processing::pending()->fail(ProcessingStep::Enriching, 'reason'))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => $ready->start(ProcessingStep::Extracting))->toThrow(InvalidProcessingTransition::class)
        ->and(fn () => $failed->complete(ProcessingStep::Extracting))->toThrow(InvalidProcessingTransition::class);
});

test('a failure needs a reason', function () {
    Processing::pending()->start(ProcessingStep::Extracting)->fail(ProcessingStep::Extracting, ' ');
})->throws(InvalidArgumentException::class);
