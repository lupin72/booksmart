<?php

namespace App\Search\Domain;

use InvalidArgumentException;

/**
 * Splits a Bookmark's Content into Chunks of about `maxTokens` tokens, each
 * searchable on its own (ADR-0008). Tokens are estimated at four characters
 * each, so no tokenizer is needed. Paragraphs are kept whole when they fit;
 * a longer paragraph is cut between sentences, a longer sentence between
 * words, and only a word longer than a Chunk is cut inside it.
 */
final readonly class Chunking
{
    private const int CHARACTERS_PER_TOKEN = 4;

    private int $maxCharacters;

    public function __construct(int $maxTokens = 500)
    {
        if ($maxTokens < 1) {
            throw new InvalidArgumentException('A Chunk holds at least one token.');
        }

        $this->maxCharacters = $maxTokens * self::CHARACTERS_PER_TOKEN;
    }

    /**
     * @return list<string>
     */
    public function split(string $content): array
    {
        $chunks = [];
        $current = '';

        foreach ($this->pieces($content) as [$separator, $piece]) {
            $candidate = $current === '' ? $piece : $current.$separator.$piece;

            if (mb_strlen($candidate) <= $this->maxCharacters) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $chunks[] = $current;
            }

            $current = $piece;
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * The Content as pieces no longer than a Chunk, each with the separator
     * that joins it to the previous piece.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function pieces(string $content): array
    {
        $pieces = [];

        foreach ($this->parts(trim($content), '/\n\s*\n/u') as $paragraph) {
            $separator = "\n\n";

            foreach ($this->fit($paragraph, ['/(?<=[.!?…])\s+/u', '/\s+/u']) as $piece) {
                $pieces[] = [$separator, $piece];
                $separator = ' ';
            }
        }

        return $pieces;
    }

    /**
     * Cuts the text with the first pattern, and any part still too long with
     * the next ones; what no pattern can cut is cut every `maxCharacters`.
     *
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function fit(string $text, array $patterns): array
    {
        if (mb_strlen($text) <= $this->maxCharacters) {
            return [$text];
        }

        if ($patterns === []) {
            return mb_str_split($text, $this->maxCharacters);
        }

        $pattern = array_shift($patterns);
        $fitted = [];

        foreach ($this->parts($text, $pattern) as $part) {
            array_push($fitted, ...$this->fit($part, $patterns));
        }

        return $fitted;
    }

    /**
     * @return list<string>
     */
    private function parts(string $text, string $pattern): array
    {
        $parts = preg_split($pattern, $text) ?: [];

        return array_values(array_filter(array_map(trim(...), $parts), fn (string $part) => $part !== ''));
    }
}
