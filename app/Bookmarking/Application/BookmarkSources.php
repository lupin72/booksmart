<?php

namespace App\Bookmarking\Application;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\InstalledPlugins;
use Booksmart\Contracts\Sources\BookmarkSource;

/**
 * The Sources a Workspace can Import from: the BookmarkSources of the
 * Plugins it enabled, each known as "{plugin id}/{source id}".
 */
final readonly class BookmarkSources
{
    public function __construct(
        private InstalledPlugins $installed,
        private EnabledPlugins $enabledPlugins,
    ) {}

    /**
     * @return array<string, BookmarkSource>
     */
    public function availableIn(WorkspaceId $workspaceId): array
    {
        $sources = [];

        foreach ($this->installed->extensions(BookmarkSource::class) as $extension) {
            if ($extension->pluginId !== null && $this->enabledPlugins->isEnabled($extension->pluginId, $workspaceId)) {
                $sources[$extension->pluginId.'/'.$extension->extension->id()] = $extension->extension;
            }
        }

        return $sources;
    }

    /**
     * For the Import form.
     *
     * @return list<array{id: string, name: string}>
     */
    public function choicesIn(WorkspaceId $workspaceId): array
    {
        $choices = [];

        foreach ($this->availableIn($workspaceId) as $id => $source) {
            $choices[] = ['id' => $id, 'name' => $source->name()];
        }

        return $choices;
    }
}
