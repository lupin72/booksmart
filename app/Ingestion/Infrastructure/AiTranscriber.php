<?php

namespace App\Ingestion\Infrastructure;

use App\Identity\Domain\AiProvider;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Edition;
use App\Identity\Read\ProviderCredentials;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\Transcriber;
use Booksmart\Contracts\Ingestion\TranscriptionRequest;
use Illuminate\Contracts\Config\Repository as Config;
use Laravel\Ai\AiManager;
use Laravel\Ai\Transcription;

/**
 * The core Transcriber: the Laravel AI SDK's transcription API, with the
 * provider (Groq or OpenAI) and model from config('booksmart.transcription').
 *
 * Whose key pays (ADR-0003): the Workspace's own Provider Credentials for
 * the configured provider, else for another provider that transcribes (with
 * that provider's default model). On the SaaS a Workspace without them
 * cannot transcribe; self-hosted falls back to the installation's key.
 */
final readonly class AiTranscriber implements Transcriber
{
    public function __construct(
        private ProviderCredentials $credentials,
        private AiManager $ai,
        private Config $config,
    ) {}

    public function transcribe(TranscriptionRequest $request): string
    {
        [$provider, $model] = $this->providerFor(WorkspaceId::fromString($request->workspaceId));

        return trim(Transcription::fromPath($request->audioPath, 'audio/mpeg')
            ->timeout($this->config->integer('booksmart.transcription.timeout'))
            ->when($request->language !== null, fn ($pending) => $pending->language((string) $request->language))
            ->generate($provider, $model)
            ->text);
    }

    /**
     * @return array{0: string|list<string>|null, 1: string|null}
     *
     * @throws ExtractionFailed
     */
    private function providerFor(WorkspaceId $workspaceId): array
    {
        $name = $this->configured('booksmart.transcription.provider');
        $model = $this->configured('booksmart.transcription.model');
        $configuredDriver = $this->config->get('ai.providers.'.($name ?? $this->config->string('ai.default_for_transcription')).'.driver');

        foreach ($this->workspaceProviders($configuredDriver) as $provider) {
            $credentials = $this->credentials->providerConfig($workspaceId, $provider);

            if ($credentials !== null) {
                return [[$this->ai->build($credentials)->name()], $provider->value === $configuredDriver ? $model : null];
            }
        }

        if (Edition::current() === Edition::Saas) {
            throw new ExtractionFailed('This Workspace has no Provider Credentials for transcription. An Owner can add a Groq or OpenAI key in Settings → AI providers.');
        }

        return [$name, $model];
    }

    /**
     * Providers that transcribe, the configured one first.
     *
     * @return list<AiProvider>
     */
    private function workspaceProviders(mixed $configuredDriver): array
    {
        $providers = array_values(array_filter(
            AiProvider::cases(),
            fn (AiProvider $provider) => in_array('transcription', $provider->powers(), true),
        ));

        usort($providers, fn (AiProvider $a, AiProvider $b) => ($b->value === $configuredDriver) <=> ($a->value === $configuredDriver));

        return $providers;
    }

    private function configured(string $key): ?string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
