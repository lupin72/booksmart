<?php

namespace App\Ingestion\Infrastructure;

use Booksmart\Contracts\Ingestion\Transcriber;
use Illuminate\Contracts\Config\Repository as Config;
use Laravel\Ai\Transcription;

/**
 * The core Transcriber: the Laravel AI SDK's transcription API, with the
 * provider (Groq or OpenAI) and model from config('booksmart.transcription').
 */
final readonly class AiTranscriber implements Transcriber
{
    public function __construct(private Config $config) {}

    public function transcribe(string $audioPath, ?string $language = null): string
    {
        return trim(Transcription::fromPath($audioPath, 'audio/mpeg')
            ->timeout($this->config->integer('booksmart.transcription.timeout'))
            ->when($language !== null, fn ($pending) => $pending->language((string) $language))
            ->generate($this->configured('booksmart.transcription.provider'), $this->configured('booksmart.transcription.model'))
            ->text);
    }

    private function configured(string $key): ?string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
