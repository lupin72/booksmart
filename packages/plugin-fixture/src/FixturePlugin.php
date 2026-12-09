<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Events\BookmarkCaptured;
use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkEnriched;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Booksmart\Contracts\Events\BookmarkNoteEdited;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Booksmart\Contracts\Events\BookmarkTagsEdited;
use Booksmart\Contracts\Events\ContentExtracted;
use Booksmart\Contracts\Plugins\Extensions;
use Booksmart\Contracts\Plugins\Plugin;
use Booksmart\Contracts\Plugins\Setting;

final class FixturePlugin implements Plugin
{
    public function id(): string
    {
        return 'fixture';
    }

    public function name(): string
    {
        return 'Fixture';
    }

    public function description(): string
    {
        return 'Implements every extension point, for tests.';
    }

    public function settings(): array
    {
        return [
            Setting::text('greeting', 'Greeting', 'Added to the Content the fixture extracts.'),
            Setting::secret('token', 'Access token'),
        ];
    }

    public function extensions(): Extensions
    {
        $events = [
            BookmarkCaptured::class,
            ContentExtracted::class,
            BookmarkEnriched::class,
            BookmarkIndexed::class,
            BookmarkNoteEdited::class,
            BookmarkProcessingFailed::class,
            BookmarkProcessingResumed::class,
            BookmarkTagsEdited::class,
            BookmarkDeleted::class,
        ];
        $listeners = array_fill_keys($events, [RecordBookmarkEvent::class]);
        $listeners[BookmarkTagsEdited::class][] = KeepBookmarkTags::class;

        return new Extensions(
            contentExtractors: [FixtureExtractor::class],
            bookmarkSources: [UrlListSource::class],
            transcriber: FixtureTranscriber::class,
            inputGuardrails: [FixtureInputGuardrail::class],
            outputGuardrails: [FixtureOutputGuardrail::class],
            listeners: $listeners,
            bookmarkExporters: [TagsExporter::class],
        );
    }
}
