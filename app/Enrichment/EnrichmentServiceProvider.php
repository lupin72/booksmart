<?php

namespace App\Enrichment;

use App\Enrichment\Application\EnrichBookmark;
use App\Enrichment\Application\RecordUsage;
use App\Enrichment\Application\UnlinkDeletedBookmarkUsage;
use App\Enrichment\Domain\Templates;
use App\Enrichment\Infrastructure\Ai\ClaudeSubscriptionPolicy;
use App\Enrichment\Infrastructure\DatabaseTemplates;
use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Booksmart\Contracts\Events\ContentExtracted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\EmbeddingsGenerated;
use Laravel\Ai\Events\TranscriptionGenerated;

/**
 * Wires the Enrichment bounded context and its Processing step.
 */
class EnrichmentServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        Templates::class => DatabaseTemplates::class,
    ];

    public function boot(ClaudeSubscriptionPolicy $subscription): void
    {
        $subscription->ensureAllowed();

        Event::listen([ContentExtracted::class, BookmarkProcessingResumed::class], EnrichBookmark::class);
        Event::listen([AgentPrompted::class, EmbeddingsGenerated::class, TranscriptionGenerated::class], RecordUsage::class);
        Event::listen(BookmarkDeleted::class, UnlinkDeletedBookmarkUsage::class);
    }
}
