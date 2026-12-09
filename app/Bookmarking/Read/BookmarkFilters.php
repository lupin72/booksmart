<?php

namespace App\Bookmarking\Read;

use App\Bookmarking\Domain\ProcessingState;
use Booksmart\Contracts\ContentType;

/**
 * The filters of the Bookmark list; they all apply together. A value that
 * is not one of the choices is ignored.
 */
final readonly class BookmarkFilters
{
    /**
     * @param  'read'|'unread'|null  $read
     */
    public function __construct(
        public ?string $tag = null,
        public ?ContentType $type = null,
        public bool $favourite = false,
        public ?string $read = null,
        public ?ProcessingState $state = null,
    ) {}

    /**
     * @param  array<mixed>  $input  query string values
     */
    public static function fromInput(array $input): self
    {
        $text = function (string $key) use ($input): ?string {
            $value = $input[$key] ?? null;

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        };
        $tag = $text('tag');
        $read = $text('read');

        return new self(
            tag: $tag === null ? null : mb_strtolower($tag),
            type: ContentType::tryFrom($text('type') ?? ''),
            favourite: filter_var($input['favourite'] ?? false, FILTER_VALIDATE_BOOLEAN),
            read: $read === 'read' || $read === 'unread' ? $read : null,
            state: ProcessingState::tryFrom($text('state') ?? ''),
        );
    }

    /**
     * Whether any filter is set.
     */
    public function any(): bool
    {
        return $this->tag !== null || $this->type !== null || $this->favourite || $this->read !== null || $this->state !== null;
    }

    /**
     * The choices for each filter in a Workspace.
     *
     * @param  list<string>  $tags  the Workspace's tags
     * @return array{tags: list<string>, types: list<string>, states: list<string>}
     */
    public static function choices(array $tags): array
    {
        return [
            'tags' => $tags,
            'types' => array_map(fn (ContentType $type) => $type->value, ContentType::cases()),
            'states' => array_map(fn (ProcessingState $state) => $state->value, ProcessingState::cases()),
        ];
    }

    /**
     * @return array{tag: ?string, type: ?string, favourite: bool, read: ?string, state: ?string}
     */
    public function toArray(): array
    {
        return [
            'tag' => $this->tag,
            'type' => $this->type?->value,
            'favourite' => $this->favourite,
            'read' => $this->read,
            'state' => $this->state?->value,
        ];
    }
}
