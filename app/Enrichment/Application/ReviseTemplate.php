<?php

namespace App\Enrichment\Application;

use App\Enrichment\Domain\CustomField;
use App\Enrichment\Domain\InvalidTemplate;
use App\Enrichment\Domain\Templates;
use Booksmart\Contracts\ContentType;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;

/**
 * An Owner edits a Template: the change is saved as its next version. Existing
 * Digests are left as they are; Reprocess is always the Owner's choice.
 */
final readonly class ReviseTemplate
{
    public function __construct(
        private Templates $templates,
        private Config $config,
        private ConnectionInterface $db,
    ) {}

    /**
     * @param  list<CustomField>  $customFields
     *
     * @throws InvalidTemplate
     */
    public function handle(string $workspaceId, ContentType $contentType, string $instructions, array $customFields): void
    {
        $this->db->transaction(function () use ($workspaceId, $contentType, $instructions, $customFields): void {
            $revised = $this->templates->current($workspaceId, $contentType)
                ->revise($instructions, $customFields, $this->config->integer('booksmart.enrichment.max_custom_fields'));

            $this->templates->add($workspaceId, $revised);
        });
    }
}
