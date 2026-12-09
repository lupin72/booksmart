<?php

namespace App\Enrichment\Domain;

/**
 * An extra Digest field defined in a Template, beyond the fixed ones.
 */
final readonly class CustomField
{
    /**
     * The name the model output and the stored Digest use for the field.
     */
    public string $key;

    /**
     * @throws InvalidTemplate when the name has no letters or digits
     */
    public function __construct(
        public string $name,
        public CustomFieldType $type,
        public string $description = '',
    ) {
        $key = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '_', mb_strtolower(trim($name))), '_');

        if ($key === '') {
            throw new InvalidTemplate('Every Custom Field needs a name.');
        }

        $this->key = $key;
    }

    /**
     * @return array{name: string, type: string, description: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'type' => $this->type->value, 'description' => $this->description];
    }
}
