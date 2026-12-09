<?php

namespace App\Enrichment\Application;

use App\Bookmarking\Application\BookmarkUnderProcessing;
use App\Bookmarking\Application\ProcessingStepFailed;
use App\Bookmarking\Application\ProcessingStepListener;
use App\Bookmarking\Application\ProcessingSteps;
use App\Bookmarking\Domain\ProcessingStep;
use App\Bookmarking\Read\WorkspaceTags;
use App\Enrichment\Domain\CustomField;
use App\Enrichment\Domain\Digest;
use App\Enrichment\Domain\DigestPrompt;
use App\Enrichment\Domain\Templates;
use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Enrichment\Infrastructure\DigestStore;
use App\Identity\Domain\WorkspaceId;
use App\Ingestion\Read\Contents;
use App\Ingestion\Read\Recordings;
use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use InvalidArgumentException;

/**
 * The Enrichment step, started by ContentExtracted: writes the Digest from the
 * Content with the Workspace's Template, in the Workspace Language, preferring
 * the Workspace's existing tags. The Guardrail chains run around the model
 * (ADR-0009): their hits Flag the Bookmark, an invalid Digest is retried once.
 */
final class EnrichBookmark extends ProcessingStepListener
{
    /** An invalid Digest is asked for once more (ADR-0009). */
    private const int DIGEST_ATTEMPTS = 2;

    public function __construct(
        private readonly Contents $contents,
        private readonly Templates $templates,
        private readonly WorkspaceTags $tags,
        private readonly DigestStore $digests,
        private readonly EnrichmentModel $model,
        private readonly PartSummaries $partSummaries,
        private readonly Recordings $recordings,
        private readonly Guardrails $guardrails,
    ) {}

    protected function step(): ProcessingStep
    {
        return ProcessingStep::Enriching;
    }

    protected function perform(BookmarkUnderProcessing $bookmark, ProcessingSteps $steps): void
    {
        $content = $this->contents->find(WorkspaceId::fromString($bookmark->workspaceId), $bookmark->id)
            ?? throw new ProcessingStepFailed('The Bookmark has no Content to enrich.');

        $template = $this->templates->current($bookmark->workspaceId, $bookmark->contentType ?? ContentType::Article);
        $language = $this->templates->workspaceLanguage($bookmark->workspaceId);

        $workspaceId = WorkspaceId::fromString($bookmark->workspaceId);
        $context = new GuardrailContext($bookmark->id, $bookmark->workspaceId, $bookmark->url, $language, $bookmark->language);
        $screened = $this->guardrails->screenContent($content, $context);

        $prompt = new DigestPrompt(
            template: $template,
            workspaceLanguage: $language,
            workspaceTags: $this->tags->of($bookmark->workspaceId),
            title: $bookmark->title ?? $bookmark->url,
            url: $bookmark->url,
            content: $this->partSummaries->condense($workspaceId, $screened->content, $language, $bookmark->title ?? $bookmark->url, $bookmark->url),
        );

        [$digest, $review] = $this->writeDigest($workspaceId, new DigestAgent($prompt->instructions(), $template->customFields), $prompt, $template->customFields, $screened->content, $context);

        $seconds = $this->recordings->durationSeconds($bookmark->workspaceId, $bookmark->id);

        if ($seconds !== null) {
            $digest = $digest->withEstimatedMinutes((int) ceil($seconds / 60));
        }

        $this->digests->put($bookmark->workspaceId, $bookmark->id, $digest, $language, $template);

        $steps->completeEnrichment(
            $bookmark->id,
            $digest->suggestedTags,
            $template->version,
            self::flagReason([...$screened->flagReasons, ...$review->flagReasons]),
        );
    }

    /**
     * Ask the model for the Digest and run the output Guardrails on it. A
     * Digest they find invalid is asked for once more, then the step Fails.
     *
     * @param  list<CustomField>  $customFields
     * @return array{Digest, DigestReview}
     */
    private function writeDigest(WorkspaceId $workspaceId, DigestAgent $agent, DigestPrompt $prompt, array $customFields, string $content, GuardrailContext $context): array
    {
        for ($attempt = 1; $attempt <= self::DIGEST_ATTEMPTS; $attempt++) {
            $output = $this->model->prompt($workspaceId, $agent, $prompt->message())->toArray();

            $review = $this->guardrails->reviewDigest(new DigestDraft($output), $content, $context);

            if ($review->isInvalid()) {
                continue;
            }

            try {
                return [Digest::fromModelOutput($output, $customFields), $review];
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        throw new ProcessingStepFailed('The AI model did not answer with a valid Digest.');
    }

    /**
     * @param  list<string>  $reasons
     */
    private static function flagReason(array $reasons): ?string
    {
        return $reasons === [] ? null : implode(' ', array_unique($reasons));
    }
}
