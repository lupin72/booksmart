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
use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Illuminate\Contracts\Config\Repository as Config;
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
        private readonly Config $config,
        private readonly Guardrails $guardrails,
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
        $context = new GuardrailContext($bookmark->id, $bookmark->workspaceId, $bookmark->url, $language, $bookmark->language);

        $screened = $this->guardrails->screenContent($content, $context);

        $prompt = new DigestPrompt(
            template: $template,
            workspaceLanguage: $language,
            workspaceTags: $this->tags->of($bookmark->workspaceId),
            title: $bookmark->title ?? $bookmark->url,
            url: $bookmark->url,
            content: mb_substr($screened->content, 0, $this->config->integer('booksmart.enrichment.max_content_characters')),
        );

        [$digest, $review] = $this->writeDigest($prompt, $screened->content, $context);

        $this->digests->put($bookmark->workspaceId, $bookmark->id, $digest, $language, $template->version);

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
     * @return array{Digest, DigestReview}
     */
    private function writeDigest(DigestPrompt $prompt, string $content, GuardrailContext $context): array
    {
        for ($attempt = 1; $attempt <= self::DIGEST_ATTEMPTS; $attempt++) {
            $output = new DigestAgent($prompt->instructions())->prompt(
                $prompt->message(),
                provider: $this->configured('booksmart.enrichment.provider'),
                model: $this->configured('booksmart.enrichment.model'),
            )->toArray();

            $review = $this->guardrails->reviewDigest(new DigestDraft($output), $content, $context);

            if ($review->isInvalid()) {
                continue;
            }

            try {
                return [Digest::fromModelOutput($output), $review];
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

    /**
     * A configured name, or null (the config/ai.php default) when it is unset or empty.
     */
    private function configured(string $key): ?string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
