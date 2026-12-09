<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\Http\FetchFailed;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractedContent;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;

/**
 * X (Twitter) posts, read from X's public oEmbed endpoint (no token, no
 * scraping: ADR-0010). A post Captured with Provided Content (the browser
 * extension, or the text in an X data archive) is read from it instead.
 */
final readonly class XPostExtractor implements ContentExtractor
{
    public const string OEMBED_ENDPOINT = 'https://publish.x.com/oembed';

    public const string UNAVAILABLE = 'X does not share this post publicly (it may be deleted, private or age-restricted). Save it with the Booksmart browser extension, or Import your X data archive.';

    public function __construct(private GuardedHttpClient $http) {}

    public function priority(): int
    {
        return 20;
    }

    public function claims(ExtractionRequest $request): bool
    {
        return PostAddress::x($request->url) !== null;
    }

    public function extract(ExtractionRequest $request): ExtractedContent
    {
        if ($request->providedContent !== null) {
            return (Post::fromHtml($request->providedContent) ?? throw new ExtractionFailed(self::UNAVAILABLE))->content('X');
        }

        $address = PostAddress::x($request->url) ?? throw new ExtractionFailed(self::UNAVAILABLE);

        try {
            $response = $this->http->get(self::OEMBED_ENDPOINT.'?'.http_build_query([
                'url' => $address->url,
                'omit_script' => 'true',
                'dnt' => 'true',
            ]));
        } catch (FetchFailed) {
            throw new ExtractionFailed(self::UNAVAILABLE);
        }

        $embed = json_decode($response->body, true);

        if (! is_array($embed) || ! is_string($embed['html'] ?? null)) {
            throw new ExtractionFailed(self::UNAVAILABLE);
        }

        $author = is_string($embed['author_name'] ?? null) && $embed['author_name'] !== '' ? $embed['author_name'] : null;

        return (Post::fromHtml($embed['html'], $author) ?? throw new ExtractionFailed(self::UNAVAILABLE))->content('X');
    }
}
