<?php

namespace App\Enrichment\Application;

use App\Bookmarking\Application\ProcessingStepFailed;
use App\Identity\Domain\AiProvider;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Edition;
use App\Identity\Read\ProviderCredentials;
use BeyondCode\ClaudeCode\Exceptions\InvalidTokenException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\AiManager;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Chooses which AI provider runs a Workspace's Enrichment and prompts it
 * (ADR-0003):
 *
 * 1. the Workspace's own Provider Credentials (Anthropic, else OpenAI), when it has them;
 * 2. otherwise, on the SaaS, nothing: the step Fails with a clear reason;
 * 3. otherwise (self-hosted) the configured provider, e.g. `claude-code`,
 *    falling back to the configured fallback provider (e.g. `anthropic`)
 *    when the first one is rate limited.
 *
 * Provider errors a retry cannot fix become ProcessingStepFailed with a
 * reason for the Member; a rejected subscription token also raises
 * SubscriptionTokenRejected so the Instance Admin hears about it.
 */
final readonly class EnrichmentModel
{
    /**
     * Workspace keys usable for Enrichment, in order of preference.
     */
    private const array WORKSPACE_PROVIDERS = [AiProvider::Anthropic, AiProvider::OpenAI];

    public function __construct(
        private ProviderCredentials $credentials,
        private AiManager $ai,
        private Config $config,
        private Dispatcher $events,
    ) {}

    /**
     * @throws ProcessingStepFailed
     */
    public function prompt(WorkspaceId $workspaceId, Agent&HasStructuredOutput $agent, string $message): StructuredAgentResponse
    {
        return $this->structured($this->run($workspaceId, $agent, $message));
    }

    /**
     * Prompts an Agent that answers in plain text, e.g. a part summary.
     *
     * @throws ProcessingStepFailed
     */
    public function text(WorkspaceId $workspaceId, Agent $agent, string $message): string
    {
        return trim($this->run($workspaceId, $agent, $message)->text);
    }

    /**
     * @throws ProcessingStepFailed
     */
    private function run(WorkspaceId $workspaceId, Agent $agent, string $message): AgentResponse
    {
        $attempts = $this->attemptsFor($workspaceId);

        foreach ($attempts as $index => [$provider, $model]) {
            $isLast = $index === array_key_last($attempts);

            try {
                return $agent->prompt($message, provider: $provider, model: $model);
            } catch (InvalidTokenException $e) {
                $this->events->dispatch(new SubscriptionTokenRejected($e->provider, $e->getMessage()));

                throw new ProcessingStepFailed('The Claude subscription token was rejected or has expired. The Instance Admin has been notified; Reprocess the Bookmark once it is renewed.');
            } catch (RateLimitedException) {
                if ($isLast) {
                    throw new ProcessingStepFailed('The AI provider\'s usage limit was reached and no fallback provider is configured. Reprocess the Bookmark later.');
                }
            } catch (InvalidApiKeyException) {
                throw new ProcessingStepFailed('The AI provider rejected the API key. An Owner can check the Workspace\'s Provider Credentials in Settings → AI providers.');
            }
        }

        throw new ProcessingStepFailed('No AI provider is configured for Enrichment.');
    }

    /**
     * @throws ProcessingStepFailed
     */
    private function structured(AgentResponse $response): StructuredAgentResponse
    {
        return $response instanceof StructuredAgentResponse
            ? $response
            : throw new ProcessingStepFailed('The AI model did not answer with a valid Digest.');
    }

    /**
     * The providers to try, in order, each with its model (null: the provider's default).
     *
     * @return non-empty-list<array{0: string|null, 1: string|null}>
     *
     * @throws ProcessingStepFailed
     */
    private function attemptsFor(WorkspaceId $workspaceId): array
    {
        foreach (self::WORKSPACE_PROVIDERS as $provider) {
            $config = $this->credentials->providerConfig($workspaceId, $provider);

            if ($config !== null) {
                return [[$this->ai->build($config)->name(), null]];
            }
        }

        if (Edition::current() === Edition::Saas) {
            throw new ProcessingStepFailed('This Workspace has no Provider Credentials for Enrichment. An Owner can add an Anthropic or OpenAI key in Settings → AI providers.');
        }

        $attempts = [[$this->configured('booksmart.enrichment.provider'), $this->configured('booksmart.enrichment.model')]];

        $fallback = $this->configured('booksmart.enrichment.fallback_provider');

        if ($fallback !== null) {
            $attempts[] = [$fallback, $this->configured('booksmart.enrichment.fallback_model')];
        }

        return $attempts;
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
