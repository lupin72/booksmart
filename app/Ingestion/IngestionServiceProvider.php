<?php

namespace App\Ingestion;

use App\Bookmarking\Application\ImportedContent;
use App\Bookmarking\Application\WaitingBookmarkLetIn;
use App\Identity\Application\WorkspaceDeleting;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\InstalledPlugins;
use App\Identity\Read\PluginExtension;
use App\Ingestion\Application\ContentExtractors;
use App\Ingestion\Application\ExtractContent;
use App\Ingestion\Application\ForgetDeletedBookmark;
use App\Ingestion\Application\ForgetWorkspaceFiles;
use App\Ingestion\Application\KeepImportedContent;
use App\Ingestion\Application\Transcription\Transcribers;
use App\Ingestion\Application\Transcription\TranscriptReady;
use App\Ingestion\Infrastructure\AiTranscriber;
use App\Ingestion\Infrastructure\Extractors\ArticleExtractor;
use App\Ingestion\Infrastructure\Extractors\MediaExtractor;
use App\Ingestion\Infrastructure\Extractors\PdfExtractor;
use App\Ingestion\Infrastructure\Http\DnsHostResolver;
use App\Ingestion\Infrastructure\Http\HostResolver;
use App\Ingestion\Infrastructure\Http\SsrfGuardedHttpClient;
use App\Ingestion\Infrastructure\OriginalFiles;
use App\Ingestion\Infrastructure\Pdf\Poppler;
use Booksmart\Contracts\Events\BookmarkCaptured;
use Booksmart\Contracts\Events\BookmarkDeleted;
use Booksmart\Contracts\Events\BookmarkProcessingResumed;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\Transcriber;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Process\Factory as Process;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * Wires the Ingestion bounded context: the guarded HTTP client, the
 * ContentExtractors (core ones are tagged here; Plugins declare theirs in
 * their Extensions), the Transcribers and the Extraction step.
 */
class IngestionServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        HostResolver::class => DnsHostResolver::class,
        ImportedContent::class => KeepImportedContent::class,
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

            return new ContentExtractors(
                [...PluginExtension::ofCore($extractors), ...$app->make(InstalledPlugins::class)->extensions(ContentExtractor::class)],
                $app->make(EnabledPlugins::class),
            );
        });

        $this->app->bind(Transcribers::class, fn (Application $app) => new Transcribers(
            $app->make(AiTranscriber::class),
            $app->make(InstalledPlugins::class)->extensions(Transcriber::class),
            $app->make(EnabledPlugins::class),
        ));

        $this->registerPdfExtraction();
    }

    private function registerPdfExtraction(): void
    {
        $this->app->bind(Poppler::class, fn (Application $app) => new Poppler(
            $app->make(Process::class),
            $app->make(Config::class)->integer('booksmart.pdf.timeout'),
            $app->make(Config::class)->integer('booksmart.pdf.max_pages'),
        ));

        $this->app->bind(OriginalFiles::class, fn (Application $app) => new OriginalFiles(
            $app->make(ConnectionInterface::class),
            $app->make(Filesystems::class),
            $app->make(Config::class)->string('booksmart.pdf.disk'),
        ));

        $this->app->bind(PdfExtractor::class, fn (Application $app) => new PdfExtractor(
            $app->make(GuardedHttpClient::class),
            $app->make(Poppler::class),
            $app->make(OriginalFiles::class),
            $app->make(Config::class)->integer('booksmart.pdf.max_bytes'),
        ));

        $this->app->tag([PdfExtractor::class], ContentExtractor::class);
    }

    public function boot(): void
    {
        Event::listen([BookmarkCaptured::class, BookmarkProcessingResumed::class, WaitingBookmarkLetIn::class], ExtractContent::class);
        Event::listen(TranscriptReady::class, ExtractContent::class);
        Event::listen(BookmarkDeleted::class, ForgetDeletedBookmark::class);
        Event::listen(WorkspaceDeleting::class, ForgetWorkspaceFiles::class);
    }
}
