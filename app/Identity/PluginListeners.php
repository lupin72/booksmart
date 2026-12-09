<?php

namespace App\Identity;

use Booksmart\Contracts\Events\BookmarkEvent;
use Illuminate\Events\Dispatcher;

/**
 * The listeners each installed Plugin declares, by public event, so an
 * event can be delivered to one Plugin alone (e.g. replayed to a Plugin
 * that was just enabled).
 */
final class PluginListeners
{
    /** @var array<string, array<class-string, list<class-string>>> plugin id => event => listeners */
    private array $listeners = [];

    public function __construct(private readonly Dispatcher $events) {}

    /**
     * @param  class-string  $event
     * @param  class-string  $listener
     */
    public function add(string $pluginId, string $event, string $listener): void
    {
        $this->listeners[$pluginId][$event][] = $listener;
    }

    /**
     * Whether the Plugin listens to the event.
     *
     * @param  class-string  $event
     */
    public function listensTo(string $pluginId, string $event): bool
    {
        return ($this->listeners[$pluginId][$event] ?? []) !== [];
    }

    /**
     * Hand the event to the Plugin's own listeners of it (queued when they
     * implement ShouldQueue), whatever other Plugins listen.
     */
    public function deliver(string $pluginId, BookmarkEvent $event): void
    {
        foreach ($this->listeners[$pluginId][$event::class] ?? [] as $listener) {
            $this->events->makeListener($listener)($event::class, [$event]);
        }
    }
}
