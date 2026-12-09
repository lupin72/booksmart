<?php

namespace App\Enrichment\Read;

final readonly class DigestView
{
    /**
     * @param  list<string>  $keyPoints
     * @param  list<string>  $suggestedTags
     * @param  list<array{name: string, type: string, value: string|list<string>}>  $customFields
     */
    public function __construct(
        public string $summary,
        public array $keyPoints,
        public array $suggestedTags,
        public string $contentType,
        public int $estimatedMinutes,
        public string $language,
        public int $templateVersion,
        public array $customFields,
        public int $currentTemplateVersion,
        public bool $outOfDate,
    ) {}
}
