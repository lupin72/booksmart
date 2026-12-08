<?php

namespace App\Enrichment\Infrastructure\Ai;

use App\Identity\Edition;
use Illuminate\Contracts\Config\Repository as Config;
use RuntimeException;

/**
 * The `claude-code` driver runs on one person's Claude subscription, which
 * must never serve other people's requests (ADR-0003). On the SaaS the
 * application refuses to boot when it is configured.
 */
final readonly class ClaudeSubscriptionPolicy
{
    private const string DRIVER = 'claude-code';

    public function __construct(private Config $config) {}

    /**
     * @throws RuntimeException on the SaaS when the claude-code driver is configured
     */
    public function ensureAllowed(): void
    {
        if (Edition::current() !== Edition::Saas) {
            return;
        }

        foreach (['booksmart.enrichment.provider', 'booksmart.enrichment.fallback_provider', 'ai.default'] as $key) {
            $provider = $this->config->get($key);

            if (is_string($provider) && $provider !== '' && $this->driverOf($provider) === self::DRIVER) {
                $this->refuse("[{$key}] uses it");
            }
        }

        if (filled($this->config->get('claude-code.token'))) {
            $this->refuse('CLAUDE_CODE_OAUTH_TOKEN is set');
        }
    }

    private function driverOf(string $provider): string
    {
        $driver = $this->config->get("ai.providers.{$provider}.driver");

        return is_string($driver) ? $driver : $provider;
    }

    private function refuse(string $why): never
    {
        throw new RuntimeException(
            "The claude-code driver (a personal Claude subscription) is for self-hosted installations only, but {$why} with BOOKSMART_EDITION=saas. "
            .'On the SaaS, Workspaces use their own Provider Credentials (ADR-0003).'
        );
    }
}
