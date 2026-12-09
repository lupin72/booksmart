<?php

namespace Booksmart\Contracts\Http;

/**
 * The response is larger than the size limit of the fetch. Thrown as soon as
 * the limit is known to be exceeded: from the Content-Length header before
 * the body is downloaded, or while reading the body.
 */
class ResponseTooLarge extends FetchFailed
{
    public function __construct(string $message, public readonly int $maxBytes)
    {
        parent::__construct($message);
    }
}
