<?php

namespace App\Ingestion\Application;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\PluginExtension;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;

/**
 * Every ContentExtractor of the core and of the Plugins the Bookmark's
 * Workspace enabled, asked in descending priority; the first that claims
 * the URL extracts it.
 */
final readonly class ContentExtractors
{
    /** @var list<PluginExtension<ContentExtractor>> */
    private array $extractors;

    /**
     * @param  list<PluginExtension<ContentExtractor>>  $extractors
     */
    public function __construct(array $extractors, private EnabledPlugins $enabledPlugins)
    {
        usort($extractors, fn (PluginExtension $a, PluginExtension $b) => $b->extension->priority() <=> $a->extension->priority());

        $this->extractors = $extractors;
    }

    /**
     * @throws ExtractionFailed when no extractor claims the URL
     */
    public function for(ExtractionRequest $request): ContentExtractor
    {
        foreach ($this->enabledPlugins->extensionsFor($this->extractors, WorkspaceId::fromString($request->workspaceId)) as $extractor) {
            if ($extractor->claims($request)) {
                return $extractor;
            }
        }

        throw new ExtractionFailed('Booksmart cannot read this kind of address.');
    }
}
