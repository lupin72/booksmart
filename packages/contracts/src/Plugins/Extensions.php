<?php

namespace Booksmart\Contracts\Plugins;

use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Exports\BookmarkExporter;
use Booksmart\Contracts\Guardrails\InputGuardrail;
use Booksmart\Contracts\Guardrails\OutputGuardrail;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\Transcriber;
use Booksmart\Contracts\Sources\BookmarkSource;

/**
 * The classes a Plugin adds, by extension point. Booksmart builds each class
 * with Laravel's container (constructor injection works, PluginSettings
 * included) and uses it only for the Workspaces that enabled the Plugin.
 *
 * - ContentExtractors are asked with the core's, by descending priority.
 * - Input and output Guardrails run after the core's, in the order given.
 * - The Transcriber replaces the core's for the Workspaces that enabled the
 *   Plugin (the first enabled Plugin's, when several offer one).
 * - Listeners receive the public Bookmark events (`Events\*`) of those
 *   Workspaces. A listener is a class with a `handle($event)` method; make it
 *   implement Laravel's `ShouldQueue` to run on the queue. Do not register
 *   listeners with `Event::listen()` yourself: they would also run for
 *   Workspaces that disabled the Plugin.
 * - BookmarkExporters (since 1.1) are offered to the Owners of those
 *   Workspaces for download on the Plugins settings page.
 */
final readonly class Extensions
{
    /**
     * @param  list<class-string<ContentExtractor>>  $contentExtractors
     * @param  list<class-string<BookmarkSource>>  $bookmarkSources
     * @param  class-string<Transcriber>|null  $transcriber
     * @param  list<class-string<InputGuardrail>>  $inputGuardrails
     * @param  list<class-string<OutputGuardrail>>  $outputGuardrails
     * @param  array<class-string<BookmarkEvent>, list<class-string>>  $listeners  event class => listener classes
     * @param  list<class-string<BookmarkExporter>>  $bookmarkExporters
     */
    public function __construct(
        public array $contentExtractors = [],
        public array $bookmarkSources = [],
        public ?string $transcriber = null,
        public array $inputGuardrails = [],
        public array $outputGuardrails = [],
        public array $listeners = [],
        public array $bookmarkExporters = [],
    ) {}

    /**
     * Every class declared above, e.g. to give each of them PluginSettings.
     *
     * @return list<class-string>
     */
    public function classes(): array
    {
        return array_values(array_unique([
            ...$this->contentExtractors,
            ...$this->bookmarkSources,
            ...($this->transcriber === null ? [] : [$this->transcriber]),
            ...$this->inputGuardrails,
            ...$this->outputGuardrails,
            ...array_merge(...array_values($this->listeners)),
            ...$this->bookmarkExporters,
        ]));
    }
}
