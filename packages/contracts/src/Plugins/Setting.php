<?php

namespace Booksmart\Contracts\Plugins;

/**
 * One setting an Owner fills in for a Workspace (a text value). Every value
 * is stored encrypted; a secret one (an access token, a password) is also
 * never shown again after it is saved.
 */
final readonly class Setting
{
    private function __construct(
        public string $key,
        public string $label,
        public string $help,
        public bool $secret,
    ) {}

    /**
     * @param  string  $key  the key of the value in PluginSettings, e.g. "vault_name"
     */
    public static function text(string $key, string $label, string $help = ''): self
    {
        return new self($key, $label, $help, false);
    }

    /**
     * @param  string  $key  the key of the value in PluginSettings, e.g. "access_token"
     */
    public static function secret(string $key, string $label, string $help = ''): self
    {
        return new self($key, $label, $help, true);
    }
}
