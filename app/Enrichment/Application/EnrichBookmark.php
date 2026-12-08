<?php

namespace App\Enrichment\Application;

use App\Bookmarking\Application\BookmarkUnderProcessing;
use App\Bookmarking\Application\ProcessingStepFailed;
use App\Bookmarking\Application\ProcessingStepListener;
use App\Bookmarking\Application\ProcessingSteps;
use App\Bookmarking\Domain\ProcessingStep;
use App\Bookmarking\Read\WorkspaceTags;
use App\Enrichment\Domain\Digest;
use App\Enrichment\Domain\DigestPrompt;
use App\Enrichment\Domain\Templates;
use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Enrichment\Infrastructure\DigestStore;
use App\Ingestion\Read\Contents;
use App\Ingestion\Read\Recordings;
use Booksmart\Contracts\ContentType;
use Illuminate\Contracts\Config\Repository as Config;
use InvalidArgumentException;

/**
 * The Enrichment step, started by ContentExtracted: writes the Digest from the
 * Content with the Workspace's Template, in the Workspace Language, preferring
 * the Workspace's existing tags.
 */
final class EnrichBookmark extends ProcessingStepListener
{
    public function __construct(
        private readonly Contents $contents,
        private readonly Templates $templates,
        private readonly WorkspaceTags $tags,
        private readonly DigestStore $digests,
        private readonly Config $config,
        private readonly PartSummaries $partSummaries,
        private readonly Recordings $recordings,
    ) {}

    protected function step(): ProcessingStep
    {
        return ProcessingStep::Enriching;
    }

    protected function perform(BookmarkUnderProcessing $bookmark, ProcessingSteps $steps): void
    {
        $content = $this->contents->find($bookmark->workspaceId, $bookmark->id)
            ?? throw new ProcessingStepFailed('The Bookmark has no Content to enrich.');

        $template = $this->templates->current($bookmark->workspaceId, $bookmark->contentType ?? ContentType::Article);
        $language = $this->templates->workspaceLanguage($bookmark->workspaceId);

        $prompt = new DigestPrompt(
            template: $template,
            workspaceLanguage: $language,
            workspaceTags: $this->tags->of($bookmark->workspaceId),
            title: $bookmark->title ?? $bookmark->url,
            url: $bookmark->url,
            content: $this->partSummaries->condense($content, $language, $bookmark->title ?? $bookmark->url, $bookmark->url),
        );

        $response = new DigestAgent($prompt->instructions())->prompt(
            $prompt->message(),
            provider: $this->configured('booksmart.enrichment.provider'),
            model: $this->configured('booksmart.enrichment.model'),
        );

        try {
            $digest = Digest::fromModelOutput($response->toArray());
        } catch (InvalidArgumentException) {
            throw new ProcessingStepFailed('The AI model did not answer with a valid Digest.');
        }

        $seconds = $this->recordings->durationSeconds($bookmark->workspaceId, $bookmark->id);

        if ($seconds !== null) {
            $digest = $digest->withEstimatedMinutes((int) ceil($seconds / 60));
        }

        $this->digests->put($bookmark->workspaceId, $bookmark->id, $digest, $language, $template->version);

        $steps->completeEnrichment($bookmark->id, $digest->suggestedTags, $template->version);
    }

    /**
     * A configured name, or null (the config/ai.php default) when it is unset or empty.
     */
    private function configured(string $key): ?string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
