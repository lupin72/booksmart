<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractedContent;
use Booksmart\Contracts\Ingestion\ExtractionRequest;
use Booksmart\Contracts\Plugins\PluginSettings;

/**
 * Claims the pages of fixture.example ahead of the generic article
 * extractor: the page's text, followed by the Workspace's greeting setting.
 */
final readonly class FixtureExtractor implements ContentExtractor
{
    public function __construct(
        private GuardedHttpClient $http,
        private PluginSettings $settings,
    ) {}

    public function priority(): int
    {
        return 100;
    }

    public function claims(ExtractionRequest $request): bool
    {
        return parse_url($request->url, PHP_URL_HOST) === 'fixture.example';
    }

    public function extract(ExtractionRequest $request): ExtractedContent
    {
        $page = $this->http->get($request->url);
        $greeting = $this->settings->forWorkspace($request->workspaceId)['greeting'] ?? 'No greeting.';

        return new ExtractedContent(
            contentType: ContentType::Post,
            title: 'Fixture: '.trim((string) parse_url($request->url, PHP_URL_PATH), '/'),
            content: trim(strip_tags($page->body)).' '.$greeting,
            language: 'en',
        );
    }
}
