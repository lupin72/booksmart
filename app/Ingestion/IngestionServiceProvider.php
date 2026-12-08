<?php

namespace App\Ingestion;

use App\Ingestion\Application\ContentExtractors;
use App\Ingestion\Application\ExtractContent;
use App\Ingestion\Application\Transcription\TranscriptReady;
use App\Ingestion\Infrastructure\AiTranscriber;
use App\Ingestion\Infrastructure\Extractors\ArticleExtractor;
use App\Ingestion\Infrastructure\Extractors\MediaExtractor;
use App\Ingestion\Infrastructure\Http\DnsHostResolver;
use App\Ingestion\Infrastructure\Http\HostResolver;
use App\Ingestion\Infrastructure\Http\SsrfGuardedHttpClient;
use Booksmart\Contracts\Events\BookmarkCaptured;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\Transcriber;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * Wires the Ingestion bounded context: the guarded HTTP client, the
 * ContentExtractors (core ones are tagged here; Plugins tag theirs the same
 * way) and the Extraction step.
 */
class IngestionServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        HostResolver::class => DnsHostResolver::class,
        Transcriber::class => AiTranscriber::class,
    ];

    public function register(): void
    {
        $this->app->bind(GuardedHttpClient::class, function (Application $app) {
            $config = $app->make(Config::class);

            return new SsrfGuardedHttpClient($app->make(Http::class), $app->make(HostResolver::class), [
                'max_bytes' => $config->integer('booksmart.fetch.max_bytes'),
                'timeout' => $config->integer('booksmart.fetch.timeout'),
                'connect_timeout' => $config->integer('booksmart.fetch.connect_timeout'),
                'max_redirects' => $config->integer('booksmart.fetch.max_redirects'),
                'user_agent' => $config->string('booksmart.fetch.user_agent'),
            ]);
        });

        $this->app->tag([ArticleExtractor::class, MediaExtractor::class], ContentExtractor::class);

        $this->app->bind(ContentExtractors::class, function (Application $app) {
            $extractors = [];

            foreach ($app->tagged(ContentExtractor::class) as $extractor) {
                if (! $extractor instanceof ContentExtractor) {
                    throw new LogicException(get_debug_type($extractor).' is tagged as a ContentExtractor but does not implement '.ContentExtractor::class.'.');
                }

                $extractors[] = $extractor;
            }

            return new ContentExtractors($extractors);
        });
    }

    public function boot(): void
    {
        Event::listen([BookmarkCaptured::class, BookmarkProcessingResumed::class], ExtractContent::class);
        Event::listen(TranscriptReady::class, ExtractContent::class);
    }
}
