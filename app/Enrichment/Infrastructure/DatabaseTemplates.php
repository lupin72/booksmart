<?php

namespace App\Enrichment\Infrastructure;

use App\Enrichment\Domain\CustomField;
use App\Enrichment\Domain\CustomFieldType;
use App\Enrichment\Domain\Template;
use App\Enrichment\Domain\Templates;
use Booksmart\Contracts\ContentType;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;

/**
 * Stores every version of each Workspace Template. A Workspace's Templates
 * are seeded from DefaultTemplates the first time they are needed.
 */
final readonly class DatabaseTemplates implements Templates
{
    public function __construct(
        private ConnectionInterface $db,
        private Config $config,
    ) {}

    public function current(string $workspaceId, ContentType $contentType): Template
    {
        $this->seed($workspaceId);

        /** @var object{version: int, instructions: string, custom_fields: string} $row */
        $row = $this->db->table('templates')
            ->where('workspace_id', $workspaceId)
            ->where('content_type', $contentType->value)
            ->orderByDesc('version')
            ->first(['version', 'instructions', 'custom_fields']);

        return self::template($contentType, $row);
    }

    public function all(string $workspaceId): array
    {
        return array_map(fn (ContentType $type) => $this->current($workspaceId, $type), ContentType::cases());
    }

    public function add(string $workspaceId, Template $template): void
    {
        $now = now();

        $this->db->table('templates')->insert([
            'workspace_id' => $workspaceId,
            'content_type' => $template->contentType->value,
            'version' => $template->version,
            'instructions' => $template->instructions,
            'custom_fields' => json_encode(array_map(fn (CustomField $field) => $field->toArray(), $template->customFields), JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function workspaceLanguage(string $workspaceId): string
    {
        $language = $this->db->table('workspace_languages')->where('workspace_id', $workspaceId)->value('language');

        return is_string($language) ? $language : $this->config->string('booksmart.enrichment.language', 'en');
    }

    public function changeWorkspaceLanguage(string $workspaceId, string $language): void
    {
        $now = now();

        $this->db->table('workspace_languages')->upsert(
            [['workspace_id' => $workspaceId, 'language' => $language, 'created_at' => $now, 'updated_at' => $now]],
            ['workspace_id'],
            ['language', 'updated_at'],
        );
    }

    private function seed(string $workspaceId): void
    {
        $now = now();

        $this->db->table('templates')->insertOrIgnore(array_map(fn (ContentType $type) => [
            'workspace_id' => $workspaceId,
            'content_type' => $type->value,
            'version' => 1,
            'instructions' => DefaultTemplates::for($type)->instructions,
            'custom_fields' => '[]',
            'created_at' => $now,
            'updated_at' => $now,
        ], ContentType::cases()));
    }

    /**
     * @param  object{version: int, instructions: string, custom_fields: string}  $row
     */
    private static function template(ContentType $contentType, object $row): Template
    {
        /** @var list<array{name: string, type: string, description: string}> $fields */
        $fields = json_decode($row->custom_fields, true, flags: JSON_THROW_ON_ERROR);

        return new Template(
            $contentType,
            (int) $row->version,
            $row->instructions,
            array_map(fn (array $field) => new CustomField($field['name'], CustomFieldType::from($field['type']), $field['description']), $fields),
        );
    }
}
