<?php

namespace App\Enrichment\Read;

final readonly class DigestView
{
    /**
     * @param  list<string>  $keyPoints
     * @param  list<string>  $suggestedTags
     */
    public function __construct(
        public string $summary,
        public array $keyPoints,
        public array $suggestedTags,
        public string $contentType,
        public int $estimatedMinutes,
        public string $language,
        public int $templateVersion,
    ) {}
}
