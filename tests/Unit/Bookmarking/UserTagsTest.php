<?php

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkMetadata;
use App\Bookmarking\Domain\CanonicalUrl;
use App\Bookmarking\Domain\ProcessingStep;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\ContentType;

/**
 * @param  list<string>  $suggestedTags
 */
function enrichedBookmark(array $suggestedTags): Bookmark
{
    $bookmark = Bookmark::capture(
        BookmarkId::fromString('0190a7c4-0000-7000-8000-000000000001'),
        WorkspaceId::fromString('0190a7c4-0000-7000-8000-0000000000aa'),
        'https://fieldnotes.example/slow-web',
        CanonicalUrl::fromString('https://fieldnotes.example/slow-web'),
    );
    extractAndEnrich($bookmark, $suggestedTags);

    return $bookmark;
}

/**
 * @param  list<string>  $suggestedTags
 */
function extractAndEnrich(Bookmark $bookmark, array $suggestedTags): void
{
    $bookmark->startStep(ProcessingStep::Extracting);
    $bookmark->completeExtraction(new BookmarkMetadata(ContentType::Article, 'The case for a slower web'));
    $bookmark->startStep(ProcessingStep::Enriching);
    $bookmark->completeEnrichment($suggestedTags, 1);
    $bookmark->startStep(ProcessingStep::Indexing);
    $bookmark->completeIndexing();
}

test('adding or confirming a tag makes it a User Tag; removing it removes it', function () {
    $bookmark = enrichedBookmark(['web design', 'reading', 'performance']);

    $bookmark->tag('web design');      // confirm a Suggested Tag
    $bookmark->tag('  Slow  Web ');    // add a new one
    $bookmark->untag('reading');       // remove a Suggested Tag

    expect($bookmark->userTags())->toBe(['slow web', 'web design'])
        ->and($bookmark->suggestedTags())->toBe(['performance']);

    $bookmark->untag('web design');    // remove a User Tag

    expect($bookmark->userTags())->toBe(['slow web'])
        ->and($bookmark->suggestedTags())->toBe(['performance']);
});

test('Reprocess keeps every User Tag, replaces the Suggested Tags and never brings back a removed tag', function () {
    $bookmark = enrichedBookmark(['web design', 'reading', 'performance']);
    $bookmark->tag('web design');
    $bookmark->tag('slow web');
    $bookmark->untag('reading');

    $bookmark->reprocess();
    extractAndEnrich($bookmark, ['Web Design', 'reading', 'minimalism', 'slow web', 'css']);

    expect($bookmark->userTags())->toBe(['slow web', 'web design'])
        ->and($bookmark->suggestedTags())->toBe(['minimalism', 'css']);
});

test('adding a tag the Member removed earlier makes it a User Tag again', function () {
    $bookmark = enrichedBookmark(['reading']);
    $bookmark->untag('reading');
    $bookmark->tag('reading');

    $bookmark->reprocess();
    extractAndEnrich($bookmark, ['reading']);

    expect($bookmark->userTags())->toBe(['reading'])
        ->and($bookmark->suggestedTags())->toBe([]);
});

test('a blank tag is refused', function () {
    enrichedBookmark([])->tag("  \t ");
})->throws(InvalidArgumentException::class);
