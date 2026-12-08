<?php

namespace App\Ingestion\Application;

use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;

/**
 * Every ContentExtractor tagged in the container (core and Plugins), asked
 * in descending priority; the first that claims the URL extracts it.
 */
final readonly class ContentExtractors
{
    /** @var list<ContentExtractor> */
    private array $extractors;

    /**
     * @param  iterable<ContentExtractor>  $extractors
     */
    public function __construct(iterable $extractors)
    {
        $extractors = [...$extractors];
        usort($extractors, fn (ContentExtractor $a, ContentExtractor $b) => $b->priority() <=> $a->priority());

        $this->extractors = $extractors;
    }

    /**
     * @throws ExtractionFailed when no extractor claims the URL
     */
    public function for(ExtractionRequest $request): ContentExtractor
    {
        foreach ($this->extractors as $extractor) {
            if ($extractor->claims($request)) {
                return $extractor;
            }
        }

        throw new ExtractionFailed('Booksmart cannot read this kind of address.');
    }
}
