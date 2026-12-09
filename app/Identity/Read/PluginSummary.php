<?php

namespace App\Identity\Read;

/**
 * An installed Plugin and its state in one Workspace. `available` is false
 * on the SaaS for Plugins outside the allow-list (they cannot be enabled).
 */
final readonly class PluginSummary
{
    /**
     * @param  list<array{key: string, label: string, help: string, secret: bool, configured: bool, value: ?string}>  $settings
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public bool $available,
        public bool $enabled,
        public array $settings,
    ) {}
}
