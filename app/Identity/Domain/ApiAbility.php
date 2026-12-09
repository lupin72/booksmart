<?php

namespace App\Identity\Domain;

/**
 * What an API Token may do. A token carries only the abilities its Member chose.
 */
enum ApiAbility: string
{
    case Capture = 'bookmarks:capture';
    case Read = 'bookmarks:read';
    case Tag = 'bookmarks:tag';
    case Delete = 'bookmarks:delete';
    case Search = 'search';

    public function label(): string
    {
        return match ($this) {
            self::Capture => 'Capture Bookmarks',
            self::Read => 'List and read Bookmarks',
            self::Tag => 'Edit tags',
            self::Delete => 'Delete Bookmarks',
            self::Search => 'Search',
        };
    }
}
