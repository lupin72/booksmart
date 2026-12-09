<?php

namespace App\Enrichment;

use App\Enrichment\Application\EnrichBookmark;
use App\Enrichment\Application\Guardrails;
use App\Enrichment\Domain\Templates;
use App\Enrichment\Infrastructure\DefaultTemplates;
use App\Enrichment\Infrastructure\Guardrails\DigestSchema;
use App\Enrichment\Infrastructure\Guardrails\ExpectedLanguage;
use App\Enrichment\Infrastructure\Guardrails\ExpectedLength;
use App\Enrichment\Infrastructure\Guardrails\FlagInjectionPatterns;
use App\Enrichment\Infrastructure\Guardrails\NoInstructionsAbsentFromContent;
use App\Enrichment\Infrastructure\Guardrails\NoUrlsAbsentFromContent;
use App\Enrichment\Infrastructure\Guardrails\StripHiddenText;
use Booksmart\Contracts\Events\ContentExtracted;
use Booksmart\Contracts\Guardrails\InputGuardrail;
use Booksmart\Contracts\Guardrails\OutputGuardrail;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * Wires the Enrichment bounded context, its Processing step and the
 * Guardrail chains (the core's Guardrails are tagged here; Plugins tag
 * theirs the same way and run after them).
 */
class EnrichmentServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        Templates::class => DefaultTemplates::class,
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

        $this->app->bind(Guardrails::class, fn (Application $app) => new Guardrails(
            input: self::tagged($app, InputGuardrail::class),
            output: self::tagged($app, OutputGuardrail::class),
        ));
    }

    public function boot(): void
    {
        Event::listen(ContentExtracted::class, EnrichBookmark::class);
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
