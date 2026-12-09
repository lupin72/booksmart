<?php

namespace App\Bookmarking\Domain;

use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Events\BookmarkCaptured;
use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkEnriched;
use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Events\BookmarkIndexed;
use Booksmart\Contracts\Events\BookmarkNoteEdited;
use Booksmart\Contracts\Events\BookmarkProcessingFailed;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Booksmart\Contracts\Events\BookmarkTagsEdited;
use Booksmart\Contracts\Events\ContentExtracted;
use Booksmart\Contracts\Events\ReadyBookmark;
use InvalidArgumentException;

/**
 * The Bookmark aggregate (ADR-0005): a URL saved in one Workspace and its
 * Processing. Plain PHP, loaded and saved through a BookmarkRepository.
 *
 * Every change that other contexts or Plugins react to is recorded as a public
 * domain event from `booksmart/contracts`; the use case that saves the
 * Bookmark dispatches them with `releaseEvents()`.
 *
 * Tags: a User Tag is one a Member added or confirmed; a Suggested Tag comes
 * from Enrichment. Enrichment replaces the Suggested Tags but never touches
 * the User Tags, and never suggests again a tag the Member removed.
 */
final class Bookmark
{
    /** @var list<BookmarkEvent> */
    private array $events = [];

    /**
     * @param  list<string>  $suggestedTags
     * @param  list<string>  $userTags
     * @param  list<string>  $removedTags
     */
    private function __construct(
        public readonly BookmarkId $id,
        public readonly WorkspaceId $workspaceId,
        public readonly string $url,
        public private(set) CanonicalUrl $canonicalUrl,
        private Processing $processing,
        private ?BookmarkMetadata $metadata = null,
        private array $suggestedTags = [],
        private ?int $digestTemplateVersion = null,
        private array $userTags = [],
        private array $removedTags = [],
        private bool $favourite = false,
        private bool $read = false,
        private ?string $note = null,
        private ?string $flagReason = null,
        private ?ImportId $importId = null,
        private int $version = 0,
    ) {}

    /**
     * Capture a URL as a new, Pending Bookmark. Canonical URL uniqueness within
     * the Workspace is checked by the Capture use case before calling this.
     *
     * User Tags and the read state given here are part of the Capture (no
     * BookmarkTagsEdited): they are saved with the new Bookmark, before any
     * Processing step can load it.
     *
     * @param  list<string>  $userTags  blank tags are left out
     * @param  ?ImportId  $importId  the Import that Captured it, if any: it then waits in the Processing line behind Bookmarks Captured by hand
     */
    public static function capture(
        BookmarkId $id,
        WorkspaceId $workspaceId,
        string $url,
        CanonicalUrl $canonicalUrl,
        array $userTags = [],
        bool $read = false,
        ?ImportId $importId = null,
    ): self {
        $bookmark = new self($id, $workspaceId, $url, $canonicalUrl, Processing::pending(), userTags: self::sorted(self::normaliseTags($userTags)), read: $read, importId: $importId);
        $bookmark->record(new BookmarkCaptured($id->value, $workspaceId->value, $url));

        return $bookmark;
    }

    /**
     * Rebuild a Bookmark from storage. Only repositories call this.
     *
     * @param  list<string>  $suggestedTags
     * @param  list<string>  $userTags
     * @param  list<string>  $removedTags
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
        array $userTags = [],
        array $removedTags = [],
        bool $favourite = false,
        bool $read = false,
        ?string $note = null,
        ?string $flagReason = null,
        ?ImportId $importId = null,
        int $version = 1,
    ): self {
        return new self($id, $workspaceId, $url, $canonicalUrl, $processing, $metadata, $suggestedTags, $digestTemplateVersion, $userTags, $removedTags, $favourite, $read, $note, $flagReason, $importId, $version);
    }

    /**
     * How many times the Bookmark was saved (0: never). A save only succeeds
     * when nobody saved it since it was loaded (optimistic concurrency).
     */
    public function version(): int
    {
        return $this->version;
    }

    /**
     * The repository saved this copy. Only repositories call this.
     */
    public function saved(): void
    {
        $this->version++;
    }

    /**
     * The Import that Captured the Bookmark, or null when it was Captured by hand.
     */
    public function importId(): ?ImportId
    {
        return $this->importId;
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
     * Tags a Member added or confirmed, in alphabetical order.
     *
     * @return list<string>
     */
    public function userTags(): array
    {
        return $this->userTags;
    }

    /**
     * Tags a Member removed; Enrichment does not suggest them again.
     *
     * @return list<string>
     */
    public function removedTags(): array
    {
        return $this->removedTags;
    }

    /**
     * Add a tag, or confirm a Suggested Tag: either way it becomes a User Tag.
     *
     * @throws InvalidArgumentException when the tag is blank
     */
    public function tag(string $tag): void
    {
        $tag = self::normaliseTag($tag) ?? throw new InvalidArgumentException('A tag cannot be blank.');

        $before = $this->tags();
        $this->suggestedTags = self::without($this->suggestedTags, [$tag]);
        $this->removedTags = self::without($this->removedTags, [$tag]);
        $this->userTags = self::sorted([...self::without($this->userTags, [$tag]), $tag]);
        $this->recordTagsEdited($before);
    }

    /**
     * Remove a User Tag or a Suggested Tag. A removed tag is not suggested again.
     */
    public function untag(string $tag): void
    {
        $tag = self::normaliseTag($tag);

        if ($tag === null) {
            return;
        }

        $before = $this->tags();
        $this->userTags = self::without($this->userTags, [$tag]);
        $this->suggestedTags = self::without($this->suggestedTags, [$tag]);
        $this->removedTags = self::sorted([...self::without($this->removedTags, [$tag]), $tag]);
        $this->recordTagsEdited($before);
    }

    /**
     * Every tag of the Bookmark, User Tags and Suggested Tags, in alphabetical order.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return self::sorted(array_values(array_unique([...$this->userTags, ...$this->suggestedTags])));
    }

    public function isFavourite(): bool
    {
        return $this->favourite;
    }

    /**
     * Mark or unmark the Bookmark as one of the Member's favourites.
     */
    public function markFavourite(bool $favourite = true): void
    {
        $this->favourite = $favourite;
    }

    public function isRead(): bool
    {
        return $this->read;
    }

    /**
     * Mark the Bookmark as read, or back as unread (in the reading queue).
     */
    public function markRead(bool $read = true): void
    {
        $this->read = $read;
    }

    /**
     * The Member's personal Note, or null when there is none.
     */
    public function note(): ?string
    {
        return $this->note;
    }

    /**
     * Add, change or clear (blank text) the Note. Surrounding whitespace is
     * dropped; nothing is recorded when the Note does not change.
     */
    public function editNote(?string $note): void
    {
        $note = trim((string) $note);
        $note = $note === '' ? null : $note;

        if ($note === $this->note) {
            return;
        }

        $this->note = $note;
        $this->record(new BookmarkNoteEdited($this->id->value, $this->workspaceId->value, $note));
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
        $before = $this->processing->state;
        $this->processing = $this->processing->start($step);

        if ($this->processing->state !== $before) {
            $this->record(new ProcessingStepStarted($this->id->value, $this->workspaceId->value, $step->value));
        }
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
        $this->suggestedTags = self::without(self::normaliseTags($suggestedTags), [...$this->userTags, ...$this->removedTags]);
        $this->digestTemplateVersion = $templateVersion;
        $this->flagReason = $flagReason === null || trim($flagReason) === '' ? null : trim($flagReason);
        $this->record(new BookmarkEnriched($this->id->value, $this->workspaceId->value));
    }

    /**
     * The Bookmark is indexed for Search: it is Ready.
     *
     * @param  ?ReadyBookmark  $ready  the Bookmark with its Digest, handed to Plugins in BookmarkIndexed
     */
    public function completeIndexing(?ReadyBookmark $ready = null): void
    {
        $this->processing = $this->processing->complete(ProcessingStep::Indexing);
        $this->record(new BookmarkIndexed($this->id->value, $this->workspaceId->value, $ready));
    }

    /**
     * Extraction found that the URL redirects to another page: the Bookmark
     * keeps the URL as captured but takes the Canonical URL of that page.
     * Uniqueness within the Workspace is checked by the caller and the
     * repository.
     */
    public function followRedirect(CanonicalUrl $canonicalUrl): void
    {
        $this->canonicalUrl = $canonicalUrl;
    }

    public function failStep(ProcessingStep $step, string $reason): void
    {
        $this->processing = $this->processing->fail($step, $reason);
        $this->record(new BookmarkProcessingFailed($this->id->value, $this->workspaceId->value, $step->value, $reason));
    }

    /**
     * Retry: run again the step that failed, keeping what earlier steps did.
     * The Bookmark is Pending until its Workspace has a free Processing slot.
     *
     * @throws InvalidProcessingTransition when the Bookmark is not Failed
     */
    public function retry(): void
    {
        $step = $this->processing->failedStep;
        $this->processing = $this->processing->retry();

        assert($step !== null);
        $this->record(new BookmarkProcessingResumed($this->id->value, $this->workspaceId->value, $step->value, reprocess: false));
    }

    /**
     * Reprocess: run Processing again from Extraction. User Tags are kept;
     * the Flagged mark is cleared, as the Guardrails run again on the new
     * Enrichment.
     *
     * @throws InvalidProcessingTransition when the Bookmark is still being processed
     */
    public function reprocess(): void
    {
        $this->processing = $this->processing->reprocess();
        $this->flagReason = null;
        $this->record(new BookmarkProcessingResumed($this->id->value, $this->workspaceId->value, ProcessingStep::first()->value, reprocess: true));
    }

    /**
     * Delete the Bookmark for good, whatever its Processing state. Its
     * repository removes it; every context removes what it keeps about it on
     * BookmarkDeleted.
     */
    public function delete(): void
    {
        $this->record(new BookmarkDeleted($this->id->value, $this->workspaceId->value));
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

    /**
     * @param  list<string>  $before  the tags before the edit
     */
    private function recordTagsEdited(array $before): void
    {
        if ($this->tags() !== $before) {
            $this->record(new BookmarkTagsEdited($this->id->value, $this->workspaceId->value, $this->tags()));
        }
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
            $tag = self::normaliseTag($tag);

            if ($tag !== null && ! in_array($tag, $normalised, true)) {
                $normalised[] = $tag;
            }
        }

        return $normalised;
    }

    private static function normaliseTag(string $tag): ?string
    {
        $tag = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $tag)));

        return $tag === '' ? null : $tag;
    }

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $excluded
     * @return list<string>
     */
    private static function without(array $tags, array $excluded): array
    {
        return array_values(array_filter($tags, fn (string $tag) => ! in_array($tag, $excluded, true)));
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    private static function sorted(array $tags): array
    {
        sort($tags);

        return $tags;
    }
}
