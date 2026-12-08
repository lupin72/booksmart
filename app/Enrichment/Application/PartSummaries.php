<?php

namespace App\Enrichment\Application;

use App\Bookmarking\Application\ProcessingStepFailed;
use App\Enrichment\Domain\ContentParts;
use App\Enrichment\Domain\PartSummaryPrompt;
use App\Enrichment\Infrastructure\Ai\PartSummaryAgent;
use App\Identity\Domain\WorkspaceId;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Makes Content fit one model call (story 28): Content longer than
 * booksmart.enrichment.max_content_characters is split into parts, each part
 * is summarised, and the Digest is written from the summaries of the parts
 * (summarised again, in rounds, if even they do not fit).
 */
final readonly class PartSummaries
{
    /** Rounds of summarising before what is left is cut to fit. */
    private const int MAX_ROUNDS = 3;

    public function __construct(
        private Config $config,
        private EnrichmentModel $model,
    ) {}

    /**
     * The Content itself when it fits, else the summaries of its parts,
     * written by the Workspace's Enrichment provider (EnrichmentModel).
     *
     * @throws ProcessingStepFailed
     */
    public function condense(WorkspaceId $workspaceId, string $content, string $workspaceLanguage, string $title, string $url): string
    {
        $max = $this->config->integer('booksmart.enrichment.max_content_characters');

        for ($round = 0; $round < self::MAX_ROUNDS && mb_strlen($content) > $max; $round++) {
            $parts = ContentParts::split($content, $max);
            $count = count($parts);
            $summaries = [];

            foreach ($parts as $i => $part) {
                $prompt = new PartSummaryPrompt($workspaceLanguage, $title, $url, $i + 1, $count, $part);

                $summary = $this->model->text($workspaceId, new PartSummaryAgent($prompt->instructions()), $prompt->message());

                $summaries[] = 'Part '.($i + 1)." of {$count}:\n{$summary}";
            }

            $content = "The page was too long to read at once. These are summaries of its {$count} consecutive parts, in order.\n\n"
                .implode("\n\n", $summaries);
        }

        return mb_substr($content, 0, $max);
    }
}
