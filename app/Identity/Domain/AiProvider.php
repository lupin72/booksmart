<?php

namespace App\Identity\Domain;

/**
 * An AI provider a Workspace can bring Provider Credentials for, and what it
 * powers in Processing. The value is also its laravel/ai driver name.
 */
enum AiProvider: string
{
    case Anthropic = 'anthropic';
    case OpenAI = 'openai';
    case Groq = 'groq';

    /**
     * @return list<string>
     */
    public function powers(): array
    {
        return match ($this) {
            self::Anthropic => ['enrichment'],
            self::OpenAI => ['enrichment', 'embeddings', 'transcription'],
            self::Groq => ['transcription'],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Anthropic',
            self::OpenAI => 'OpenAI',
            self::Groq => 'Groq',
        };
    }
}
