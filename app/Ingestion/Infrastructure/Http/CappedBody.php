<?php

namespace App\Ingestion\Infrastructure\Http;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Where cURL writes a response body as it arrives: refuses to grow past
 * `$maxBytes`, which makes cURL abort the transfer at once, so a response
 * without Content-Length is never downloaded beyond the limit.
 */
final class CappedBody implements StreamInterface
{
    use StreamDecoratorTrait;

    private bool $overflowed = false;

    private StreamInterface $stream;

    public function __construct(private readonly int $maxBytes)
    {
        $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
    }

    public function write(string $string): int
    {
        if ((int) $this->stream->getSize() + strlen($string) > $this->maxBytes) {
            $this->overflowed = true;

            throw new RuntimeException("The response is larger than {$this->maxBytes} bytes.");
        }

        return $this->stream->write($string);
    }

    /**
     * Whether the response went over the limit (and the transfer was cut).
     */
    public function overflowed(): bool
    {
        return $this->overflowed;
    }
}
