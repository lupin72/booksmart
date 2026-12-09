<?php

namespace App\Ingestion\Application;

use RuntimeException;

final class ProvidedContentTooLarge extends RuntimeException
{
    public function __construct(public readonly int $maxBytes)
    {
        parent::__construct("The Provided Content is larger than {$maxBytes} bytes.");
    }
}
