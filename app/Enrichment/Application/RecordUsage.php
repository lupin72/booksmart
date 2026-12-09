<?php

namespace App\Enrichment\Application;

use App\Bookmarking\Application\ProcessingScope;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Date;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\EmbeddingsGenerated;
use Laravel\Ai\Events\TranscriptionGenerated;
use Laravel\Ai\Providers\Provider;

/**
 * Records Usage: one entry per AI call (Enrichment prompt, embeddings,
 * transcription) made during Processing, with the tokens the provider
 * reported, attributed to the Workspace, Bookmark and step of the current
 * ProcessingScope. Calls made outside Processing are not recorded.
 */
final readonly class RecordUsage
{
    public function __construct(private ConnectionInterface $db) {}

    public function handle(AgentPrompted|EmbeddingsGenerated|TranscriptionGenerated $event): void
    {
        $scope = ProcessingScope::current();

        if ($scope === null) {
            return;
        }

        [$provider, $model, $usage] = match (true) {
            $event instanceof AgentPrompted => [$event->prompt->provider, $event->response->meta->model ?? $event->prompt->model, $event->response->usage],
            default => [$event->provider, $event->response->meta->model ?? $event->model, $event->response->usage],
        };

        $this->db->table('usage_records')->insert([
            'workspace_id' => $scope['workspace_id'],
            'bookmark_id' => $scope['bookmark_id'],
            'step' => $scope['step'],
            'provider' => $provider instanceof Provider ? $provider->driver() : $provider::class,
            'model' => $model === '' ? null : $model,
            'input_tokens' => max(0, $usage->inputTokens),
            'output_tokens' => max(0, $usage->outputTokens),
            'recorded_at' => Date::now(),
        ]);
    }
}
