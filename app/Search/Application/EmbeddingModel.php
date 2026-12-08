<?php

namespace App\Search\Application;

use App\Identity\Domain\AiProvider;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Edition;
use App\Identity\Read\ProviderCredentials;
use Illuminate\Contracts\Config\Repository as Config;
use Laravel\Ai\AiManager;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Exceptions\InvalidApiKeyException;

/**
 * The installation's one embedding model (ADR-0004), from
 * config('booksmart.search.embeddings'), called through laravel/ai so Usage
 * records it. Every vector it returns has the configured dimensions and is
 * labelled with `name()`.
 *
 * Whose key pays (ADR-0003): when the configured provider is an OpenAI one
 * and the Workspace has OpenAI Provider Credentials, they are used (same
 * model). On the SaaS a Workspace without them cannot embed, unless the
 * installation embeds with a local Ollama.
 */
final readonly class EmbeddingModel
{
    public function __construct(
        private ProviderCredentials $credentials,
        private AiManager $ai,
        private Config $config,
    ) {}

    /**
     * The model every new vector is made with, as recorded next to it.
     */
    public function name(): string
    {
        return $this->configured('booksmart.search.embeddings.model')
            ?? $this->ai->embeddingProvider($this->providerName())->defaultEmbeddingsModel();
    }

    public function dimensions(): int
    {
        return $this->config->integer('booksmart.search.embeddings.dimensions');
    }

    /**
     * One vector per input, in the same order.
     *
     * @param  list<string>  $inputs
     * @return list<list<float>>
     *
     * @throws EmbeddingsUnavailable
     */
    public function embed(WorkspaceId|string $workspaceId, array $inputs): array
    {
        if ($inputs === []) {
            return [];
        }

        $provider = $this->providerFor(is_string($workspaceId) ? WorkspaceId::fromString($workspaceId) : $workspaceId);
        $model = $this->name();
        $vectors = [];

        foreach (array_chunk($inputs, max(1, $this->config->integer('booksmart.search.embeddings.batch_size'))) as $batch) {
            try {
                $response = Embeddings::for($batch)
                    ->dimensions($this->dimensions())
                    ->timeout($this->config->integer('booksmart.search.embeddings.timeout'))
                    ->generate($provider, $model);
            } catch (InvalidApiKeyException) {
                throw new EmbeddingsUnavailable('The embedding provider rejected the API key. An Owner can check the Workspace\'s Provider Credentials in Settings → AI providers.');
            }

            foreach ($response->embeddings as $vector) {
                $vectors[] = array_values($vector);
            }
        }

        return $vectors;
    }

    /**
     * @return string|list<string>
     *
     * @throws EmbeddingsUnavailable
     */
    private function providerFor(WorkspaceId $workspaceId): string|array
    {
        $name = $this->providerName();
        $driver = $this->config->get("ai.providers.{$name}.driver");

        if ($driver === AiProvider::OpenAI->value) {
            $credentials = $this->credentials->providerConfig($workspaceId, AiProvider::OpenAI);

            if ($credentials !== null) {
                return [$this->ai->build($credentials)->name()];
            }
        }

        if (Edition::current() === Edition::Saas && $driver !== 'ollama') {
            throw new EmbeddingsUnavailable('This Workspace has no Provider Credentials for embeddings. An Owner can add an OpenAI key in Settings → AI providers.');
        }

        return $name;
    }

    private function providerName(): string
    {
        return $this->configured('booksmart.search.embeddings.provider')
            ?? $this->config->string('ai.default_for_embeddings');
    }

    private function configured(string $key): ?string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
