<?php

namespace App\Enrichment\Application;

/**
 * The installation's Claude subscription token (the `claude-code` driver)
 * was rejected or has expired, so Enrichment cannot use it until the
 * Instance Admin renews it with `claude setup-token`.
 */
final readonly class SubscriptionTokenRejected
{
    public function __construct(
        public string $provider,
        public string $reason,
    ) {}
}
