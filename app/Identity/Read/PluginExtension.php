<?php

namespace App\Identity\Read;

/**
 * One extension (a ContentExtractor, a Guardrail...) and the Plugin that
 * declares it; null for the core's own.
 *
 * @template-covariant T of object
 */
final readonly class PluginExtension
{
    /**
     * @param  T  $extension
     */
    public function __construct(
        public ?string $pluginId,
        public object $extension,
    ) {}

    /**
     * @template C of object
     *
     * @param  iterable<C>  $extensions
     * @return list<PluginExtension<C>>
     */
    public static function ofCore(iterable $extensions): array
    {
        $core = [];

        foreach ($extensions as $extension) {
            $core[] = new self(null, $extension);
        }

        return $core;
    }
}
