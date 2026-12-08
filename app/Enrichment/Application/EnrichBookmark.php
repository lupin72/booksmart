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
use App\Identity\Domain\WorkspaceId;
use App\Ingestion\Read\Contents;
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
        private readonly EnrichmentModel $model,
        private readonly Config $config,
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
            content: mb_substr($content, 0, $this->config->integer('booksmart.enrichment.max_content_characters')),
        );

        $response = $this->model->prompt(WorkspaceId::fromString($bookmark->workspaceId), new DigestAgent($prompt->instructions(), $template->customFields), $prompt->message());

        try {
            $digest = Digest::fromModelOutput($response->toArray(), $template->customFields);
        } catch (InvalidArgumentException) {
            throw new ProcessingStepFailed('The AI model did not answer with a valid Digest.');
        }

        $this->digests->put($bookmark->workspaceId, $bookmark->id, $digest, $language, $template);

        $steps->completeEnrichment($bookmark->id, $digest->suggestedTags, $template->version);
    }
}
