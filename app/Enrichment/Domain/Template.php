<?php

namespace App\Enrichment\Domain;

use Booksmart\Contracts\ContentType;

/**
 * A Workspace's instructions for Enrichment of one Content Type, at one
 * version, with the Custom Fields its Digests carry. A Template is never
 * changed in place: revising it gives the next version.
 */
final readonly class Template
{
    /**
     * @param  list<CustomField>  $customFields
     */
    public function __construct(
        public ContentType $contentType,
        public int $version,
        public string $instructions,
        public array $customFields = [],
    ) {}

    /**
     * The next version of this Template.
     *
     * @param  list<CustomField>  $customFields
     *
     * @throws InvalidTemplate when the instructions are blank, there are more than $maxCustomFields Custom Fields or two share a name
     */
    public function revise(string $instructions, array $customFields, int $maxCustomFields): self
    {
        $instructions = trim($instructions);

        if ($instructions === '') {
            throw new InvalidTemplate('The instructions cannot be blank.');
        }

        if (count($customFields) > $maxCustomFields) {
            throw new InvalidTemplate("A Template has at most {$maxCustomFields} Custom Fields.");
        }

        $keys = array_map(fn (CustomField $field) => $field->key, $customFields);

        if (count($keys) !== count(array_unique($keys))) {
            throw new InvalidTemplate('Two Custom Fields cannot have the same name.');
        }

        return new self($this->contentType, $this->version + 1, $instructions, $customFields);
    }
}
