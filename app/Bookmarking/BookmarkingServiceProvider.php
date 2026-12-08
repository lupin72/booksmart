<?php

namespace App\Bookmarking;

use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Infrastructure\DatabaseBookmarkRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Bookmarking bounded context.
 */
class BookmarkingServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        BookmarkRepository::class => DatabaseBookmarkRepository::class,
    ];
}
