<?php

namespace App\Enrichment\Read;

use App\Enrichment\Domain\CustomField;
use App\Enrichment\Domain\Template;

final readonly class TemplateView
{
    /**
     * @param  list<array{name: string, type: string, description: string}>  $customFields
     */
    public function __construct(
        public string $contentType,
        public int $version,
        public string $instructions,
        public array $customFields,
    ) {}

    public static function of(Template $template): self
    {
        return new self(
            contentType: $template->contentType->value,
            version: $template->version,
            instructions: $template->instructions,
            customFields: array_map(fn (CustomField $field) => $field->toArray(), $template->customFields),
        );
    }
}
