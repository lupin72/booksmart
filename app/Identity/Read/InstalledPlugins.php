<?php

namespace App\Identity\Read;

use App\Identity\Edition;
use Booksmart\Contracts\Exports\BookmarkExporter;
use Booksmart\Contracts\Guardrails\InputGuardrail;
use Booksmart\Contracts\Guardrails\OutputGuardrail;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\Transcriber;
use Booksmart\Contracts\Plugins\Extensions;
use Booksmart\Contracts\Plugins\Plugin;
use Booksmart\Contracts\Sources\BookmarkSource;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * The Plugins installed with Composer (ADR-0006): every Plugin descriptor
 * tagged in the container by a discovered service provider, and the
 * extensions they declare. On the SaaS only the allow-listed ones are
 * available to Workspaces (config: booksmart.plugins.saas_allowed).
 */
final class InstalledPlugins
{
    /** @var array<string, Plugin>|null */
    private ?array $plugins = null;

    public function __construct(
        private readonly Container $container,
        private readonly Config $config,
    ) {}

    /**
     * @return list<Plugin> sorted by name
     */
    public function all(): array
    {
        return array_values($this->byId());
    }

    public function find(string $pluginId): ?Plugin
    {
        return $this->byId()[$pluginId] ?? null;
    }

    /**
     * Whether Workspaces of this installation may enable the Plugin.
     */
    public function isAvailable(string $pluginId): bool
    {
        if ($this->find($pluginId) === null) {
            return false;
        }

        return Edition::current() === Edition::SelfHosted
            || in_array($pluginId, $this->config->array('booksmart.plugins.saas_allowed'), true);
    }

    /**
     * Whether Workspaces start with the Plugin enabled until an Owner turns
     * it off (config: booksmart.plugins.enabled_by_default).
     */
    public function isEnabledByDefault(string $pluginId): bool
    {
        return in_array($pluginId, $this->config->array('booksmart.plugins.enabled_by_default'), true);
    }

    /**
     * The instances of one extension point that installed Plugins declare,
     * each with its Plugin's id, in Plugin order then declaration order.
     *
     * @template T of object
     *
     * @param  class-string<T>  $contract  ContentExtractor, BookmarkSource, Transcriber, InputGuardrail, OutputGuardrail or BookmarkExporter
     * @return list<PluginExtension<T>>
     */
    public function extensions(string $contract): array
    {
        $extensions = [];

        foreach ($this->all() as $plugin) {
            foreach (self::declared($plugin->extensions(), $contract) as $class) {
                $extension = $this->container->make($class);

                if (! $extension instanceof $contract) {
                    throw new LogicException("Plugin [{$plugin->id()}] declares {$class} as a {$contract}, but it does not implement it.");
                }

                $extensions[] = new PluginExtension($plugin->id(), $extension);
            }
        }

        return $extensions;
    }

    /**
     * @return list<class-string>
     */
    private static function declared(Extensions $extensions, string $contract): array
    {
        return match ($contract) {
            ContentExtractor::class => $extensions->contentExtractors,
            BookmarkSource::class => $extensions->bookmarkSources,
            Transcriber::class => $extensions->transcriber === null ? [] : [$extensions->transcriber],
            InputGuardrail::class => $extensions->inputGuardrails,
            OutputGuardrail::class => $extensions->outputGuardrails,
            BookmarkExporter::class => $extensions->bookmarkExporters,
            default => throw new LogicException("{$contract} is not a Plugin extension point."),
        };
    }

    /**
     * @return array<string, Plugin>
     */
    private function byId(): array
    {
        if ($this->plugins !== null) {
            return $this->plugins;
        }

        $plugins = [];

        foreach ($this->container->tagged(Plugin::class) as $plugin) {
            if (! $plugin instanceof Plugin) {
                throw new LogicException(get_debug_type($plugin).' is tagged as a Plugin but does not implement '.Plugin::class.'.');
            }

            if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $plugin->id()) !== 1) {
                throw new LogicException("Plugin id [{$plugin->id()}] must be lower-case letters, digits and dashes.");
            }

            if (isset($plugins[$plugin->id()])) {
                throw new LogicException("Two installed Plugins have the id [{$plugin->id()}].");
            }

            $plugins[$plugin->id()] = $plugin;
        }

        uasort($plugins, fn (Plugin $a, Plugin $b) => strcasecmp($a->name(), $b->name()));

        return $this->plugins = $plugins;
    }
}
