<?php

namespace App\Identity;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
use App\Identity\Infrastructure\DatabaseWorkspacePluginRepository;
use App\Identity\Infrastructure\OnePluginSettings;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\InstalledPlugins;
use Booksmart\Contracts\Events\BookmarkEvent;
use Booksmart\Contracts\Plugins\Plugin;
use Booksmart\Contracts\Plugins\PluginSettings;
use Closure;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * Hosts the installed Plugins (ADR-0006): gives each Plugin's classes their
 * own PluginSettings and registers the listeners Plugins declare, so that
 * they only receive the events of Workspaces that enabled the Plugin. PluginListeners
 * can deliver an event to one Plugin alone. Each
 * bounded context asks InstalledPlugins for the extensions it runs
 * (ContentExtractors, Guardrails, Transcribers, BookmarkSources) and
 * EnabledPlugins for those enabled in a Workspace.
 */
class PluginsServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        WorkspacePluginRepository::class => DatabaseWorkspacePluginRepository::class,
    ];

    public function register(): void
    {
        $this->app->scoped(InstalledPlugins::class);
        $this->app->singleton(PluginListeners::class);

        $this->app->bind(PluginSettings::class, fn () => throw new LogicException(
            'PluginSettings is given only to the constructors of the classes a Plugin declares in its Extensions.'
        ));
    }

    public function boot(InstalledPlugins $installed, Dispatcher $events, PluginListeners $pluginListeners): void
    {

        foreach ($installed->all() as $plugin) {
            $classes = $plugin->extensions()->classes();

            if ($classes !== []) {
                $this->app->when($classes)
                    ->needs(PluginSettings::class)
                    ->give(fn () => new OnePluginSettings($plugin->id(), $this->app->make(WorkspacePluginRepository::class)));
            }

            foreach ($plugin->extensions()->listeners as $event => $listeners) {
                if (! is_subclass_of($event, BookmarkEvent::class)) {
                    throw new LogicException("Plugin [{$plugin->id()}] listens to {$event}, which is not a public Bookmark event (Booksmart\\Contracts\\Events).");
                }

                foreach ($listeners as $listener) {
                    $events->listen($event, $this->listenerFor($plugin, $event, $listener, $events));
                    $pluginListeners->add($plugin->id(), $event, $listener);
                }
            }
        }
    }

    /**
     * Calls the Plugin's listener (queued if it implements ShouldQueue) only
     * for events of Workspaces that enabled the Plugin.
     *
     * @return Closure(BookmarkEvent): void
     */
    private function listenerFor(Plugin $plugin, string $event, string $listener, Dispatcher $events): Closure
    {
        $pluginId = $plugin->id();

        return function (BookmarkEvent $payload) use ($pluginId, $event, $listener, $events): void {
            if (! $this->app->make(EnabledPlugins::class)->isEnabled($pluginId, WorkspaceId::fromString($payload->workspaceId))) {
                return;
            }

            $events->makeListener($listener)($event, [$payload]);
        };
    }
}
