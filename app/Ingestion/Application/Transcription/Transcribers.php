<?php

namespace App\Ingestion\Application\Transcription;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\PluginExtension;
use Booksmart\Contracts\Ingestion\Transcriber;

/**
 * Which Transcriber transcribes a Workspace's recordings: the one of the
 * first Plugin it enabled that offers one, else the core's.
 */
final readonly class Transcribers
{
    /**
     * @param  list<PluginExtension<Transcriber>>  $pluginTranscribers
     */
    public function __construct(
        private Transcriber $core,
        private array $pluginTranscribers,
        private EnabledPlugins $enabledPlugins,
    ) {}

    public function for(string $workspaceId): Transcriber
    {
        return $this->enabledPlugins->extensionsFor($this->pluginTranscribers, WorkspaceId::fromString($workspaceId))[0] ?? $this->core;
    }
}
