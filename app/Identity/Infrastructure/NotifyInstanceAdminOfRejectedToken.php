<?php

namespace App\Identity\Infrastructure;

use App\Enrichment\Application\SubscriptionTokenRejected;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Emails the Instance Admin when the Claude subscription token is rejected,
 * at most once per hour however many Bookmarks hit it.
 */
final readonly class NotifyInstanceAdminOfRejectedToken
{
    private const int QUIET_SECONDS = 3600;

    public function __construct(private Cache $cache) {}

    public function handle(SubscriptionTokenRejected $event): void
    {
        if (! $this->cache->add("booksmart.subscription-token-rejected.{$event->provider}", true, self::QUIET_SECONDS)) {
            return;
        }

        Notification::send(
            User::query()->where('is_instance_admin', true)->get(),
            new SubscriptionTokenRejectedNotification($event->reason),
        );
    }
}
