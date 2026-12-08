<?php

namespace App\Bookmarking\Domain;

use InvalidArgumentException;

/**
 * The URL cannot be Captured: it is malformed or not an absolute http(s) URL.
 */
final class InvalidUrl extends InvalidArgumentException
{
    public static function because(string $url, string $why): self
    {
        return new self("[{$url}] cannot be captured: {$why}.");
    }
}
