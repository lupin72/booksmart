<?php

namespace App\Enrichment;

use App\Bookmarking\Application\WaitingBookmarkLetIn;
use App\Enrichment\Application\EnrichBookmark;
use App\Enrichment\Application\Guardrails;
use App\Enrichment\Application\RecordUsage;
use App\Enrichment\Application\UnlinkDeletedBookmarkUsage;
use App\Enrichment\Domain\Templates;
use App\Enrichment\Infrastructure\Ai\ClaudeSubscriptionPolicy;
use App\Enrichment\Infrastructure\DatabaseTemplates;
use App\Enrichment\Infrastructure\Guardrails\DigestSchema;
use App\Enrichment\Infrastructure\Guardrails\ExpectedLanguage;
use App\Enrichment\Infrastructure\Guardrails\ExpectedLength;
use App\Enrichment\Infrastructure\Guardrails\FlagInjectionPatterns;
use App\Enrichment\Infrastructure\Guardrails\NoInstructionsAbsentFromContent;
use App\Enrichment\Infrastructure\Guardrails\NoUrlsAbsentFromContent;
use App\Enrichment\Infrastructure\Guardrails\StripHiddenText;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\InstalledPlugins;
use App\Identity\Read\PluginExtension;
use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Booksmart\Contracts\Events\ContentExtracted;
use Booksmart\Contracts\Guardrails\InputGuardrail;
use Booksmart\Contracts\Guardrails\OutputGuardrail;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\EmbeddingsGenerated;
use Laravel\Ai\Events\TranscriptionGenerated;
use LogicException;

/**
 * Wires the Enrichment bounded context, its Processing step and the
 * Guardrail chains (the core's Guardrails are tagged here; Plugins declare
 * theirs in their Extensions and they run after the core's).
 */
class EnrichmentServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        Templates::class => DatabaseTemplates::class,
    ];

    public function register(): void
    {
        $this->app->tag([StripHiddenText::class, FlagInjectionPatterns::class], InputGuardrail::class);
        $this->app->tag([
            DigestSchema::class, // first: the others can rely on the Digest's shape
            NoUrlsAbsentFromContent::class,
            NoInstructionsAbsentFromContent::class,
            ExpectedLanguage::class,
            ExpectedLength::class,
        ], OutputGuardrail::class);

        $this->app->bind(Guardrails::class, function (Application $app) {
            $plugins = $app->make(InstalledPlugins::class);

            return new Guardrails(
                input: [...PluginExtension::ofCore(self::tagged($app, InputGuardrail::class)), ...$plugins->extensions(InputGuardrail::class)],
                output: [...PluginExtension::ofCore(self::tagged($app, OutputGuardrail::class)), ...$plugins->extensions(OutputGuardrail::class)],
                enabledPlugins: $app->make(EnabledPlugins::class),
            );
        });
    }

    public function boot(ClaudeSubscriptionPolicy $subscription): void
    {
        $subscription->ensureAllowed();

        Event::listen([ContentExtracted::class, BookmarkProcessingResumed::class, WaitingBookmarkLetIn::class], EnrichBookmark::class);
        Event::listen([AgentPrompted::class, EmbeddingsGenerated::class, TranscriptionGenerated::class], RecordUsage::class);
        Event::listen(BookmarkDeleted::class, UnlinkDeletedBookmarkUsage::class);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $contract
     * @return list<T>
     */
    private static function tagged(Application $app, string $contract): array
    {
        $guardrails = [];

        foreach ($app->tagged($contract) as $guardrail) {
            if (! $guardrail instanceof $contract) {
                throw new LogicException(get_debug_type($guardrail)." is tagged as {$contract} but does not implement it.");
            }

            $guardrails[] = $guardrail;
        }

        return $guardrails;
    }
}
