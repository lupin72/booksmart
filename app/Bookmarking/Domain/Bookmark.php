<?php

namespace App\Bookmarking\Domain;

use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Events\BookmarkCaptured;
use Booksmart\Contracts\Events\BookmarkEnriched;
use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Booksmart\Contracts\Events\ContentExtracted;

/**
 * The Bookmark aggregate (ADR-0005): a URL saved in one Workspace and its
 * Processing. Plain PHP, loaded and saved through a BookmarkRepository.
 *
 * Every change that other contexts or Plugins react to is recorded as a public
 * domain event from `booksmart/contracts`; the use case that saves the
 * Bookmark dispatches them with `releaseEvents()`.
 */
final class Bookmark
{
    /** @var list<BookmarkEvent> */
    private array $events = [];

    /**
     * @param  list<string>  $suggestedTags
     */
    private function __construct(
        public readonly BookmarkId $id,
        public readonly WorkspaceId $workspaceId,
        public readonly string $url,
        public readonly CanonicalUrl $canonicalUrl,
        private Processing $processing,
        private ?BookmarkMetadata $metadata = null,
        private array $suggestedTags = [],
        private ?int $digestTemplateVersion = null,
        private ?string $flagReason = null,
    ) {}

    /**
     * Capture a URL as a new, Pending Bookmark. Canonical URL uniqueness within
     * the Workspace is checked by the Capture use case before calling this.
     */
    public static function capture(BookmarkId $id, WorkspaceId $workspaceId, string $url, CanonicalUrl $canonicalUrl): self
    {
        $bookmark = new self($id, $workspaceId, $url, $canonicalUrl, Processing::pending());
        $bookmark->record(new BookmarkCaptured($id->value, $workspaceId->value, $url));

        return $bookmark;
    }

    /**
     * Rebuild a Bookmark from storage. Only repositories call this.
     *
     * @param  list<string>  $suggestedTags
     */
    public static function reconstitute(
        BookmarkId $id,
        WorkspaceId $workspaceId,
        string $url,
        CanonicalUrl $canonicalUrl,
        Processing $processing,
        ?BookmarkMetadata $metadata,
        array $suggestedTags,
        ?int $digestTemplateVersion,
        ?string $flagReason = null,
    ): self {
        return new self($id, $workspaceId, $url, $canonicalUrl, $processing, $metadata, $suggestedTags, $digestTemplateVersion, $flagReason);
    }

    public function processing(): Processing
    {
        return $this->processing;
    }

    public function metadata(): ?BookmarkMetadata
    {
        return $this->metadata;
    }

    /**
     * @return list<string>
     */
    public function suggestedTags(): array
    {
        return $this->suggestedTags;
    }

    /**
     * The version of the Template that produced the current Digest.
     */
    public function digestTemplateVersion(): ?int
    {
        return $this->digestTemplateVersion;
    }

    /**
     * Why a Guardrail found the Bookmark suspicious, or null when it is not
     * Flagged. Flagged is a mark on top of the Processing state: the
     * Bookmark stays usable (ADR-0009).
     */
    public function flagReason(): ?string
    {
        return $this->flagReason;
    }

    public function isFlagged(): bool
    {
        return $this->flagReason !== null;
    }

    public function startStep(ProcessingStep $step): void
    {
        $this->processing = $this->processing->start($step);
    }

    public function completeExtraction(BookmarkMetadata $metadata): void
    {
        $this->processing = $this->processing->complete(ProcessingStep::Extracting);
        $this->metadata = $metadata;
        $this->record(new ContentExtracted($this->id->value, $this->workspaceId->value));
    }

    /**
     * @param  list<string>  $suggestedTags
     * @param  ?string  $flagReason  why the Guardrails found this Enrichment suspicious; null clears an earlier Flag
     */
    public function completeEnrichment(array $suggestedTags, int $templateVersion, ?string $flagReason = null): void
    {
        $this->processing = $this->processing->complete(ProcessingStep::Enriching);
        $this->suggestedTags = self::normaliseTags($suggestedTags);
        $this->digestTemplateVersion = $templateVersion;
        $this->flagReason = $flagReason === null || trim($flagReason) === '' ? null : trim($flagReason);
        $this->record(new BookmarkEnriched($this->id->value, $this->workspaceId->value));
    }

    public function failStep(ProcessingStep $step, string $reason): void
    {
        $this->processing = $this->processing->fail($step, $reason);
        $this->record(new BookmarkProcessingFailed($this->id->value, $this->workspaceId->value, $step->value, $reason));
    }

    /**
     * The events recorded since the Bookmark was loaded; clears them.
     *
     * @return list<BookmarkEvent>
     */
    public function releaseEvents(): array
    {
        [$events, $this->events] = [$this->events, []];

        return $events;
    }

    private function record(BookmarkEvent $event): void
    {
        $this->events[] = $event;
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    private static function normaliseTags(array $tags): array
    {
        $normalised = [];

        foreach ($tags as $tag) {
            $tag = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $tag)));

            if ($tag !== '' && ! in_array($tag, $normalised, true)) {
                $normalised[] = $tag;
            }
        }

        return $normalised;
    }
}
