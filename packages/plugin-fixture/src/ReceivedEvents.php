<?php

namespace Booksmart\Plugins\Fixture;

/**
 * What RecordBookmarkEvent received in this process, for tests to read.
 */
final class ReceivedEvents
{
    /** @var list<array{event: string, bookmarkId: string, workspaceId: string, greeting: ?string}> */
    public static array $events = [];

    /**
     * @return list<string> the short names of the events received for the Bookmark, in order
     */
    public static function for(string $bookmarkId): array
    {
        return array_values(array_map(
            fn (array $received) => $received['event'],
            array_filter(self::$events, fn (array $received) => $received['bookmarkId'] === $bookmarkId),
        ));
    }
}
