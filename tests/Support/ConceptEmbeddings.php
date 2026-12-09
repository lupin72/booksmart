<?php

namespace Tests\Support;

use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;

/**
 * A fake embedding model that understands a few concepts, so tests can tell
 * meaning apart from words: texts that express the same concept (through
 * any of its words) get close vectors, whatever words they share.
 *
 *     ConceptEmbeddings::fake([
 *         'speed' => ['faster', 'page weight', 'load time'],
 *         'bread' => ['sourdough', 'loaf'],
 *     ]);
 *
 * Each concept is one axis of the vector; a text points along the axes of
 * the concepts it mentions, plus a small shared component so that no vector
 * is zero.
 */
final class ConceptEmbeddings
{
    /**
     * @param  array<string, list<string>>  $concepts  concept => words or phrases that express it
     */
    public static function fake(array $concepts): void
    {
        Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
            fn (string $input) => self::vector($concepts, $input, $prompt->dimensions),
            $prompt->inputs,
        ));
    }

    /**
     * @param  array<string, list<string>>  $concepts
     * @return list<float>
     */
    private static function vector(array $concepts, string $text, int $dimensions): array
    {
        $vector = array_fill(0, $dimensions, 0.0);
        $vector[$dimensions - 1] = 0.05;
        $text = mb_strtolower($text);

        foreach (array_values($concepts) as $axis => $phrases) {
            foreach ($phrases as $phrase) {
                $vector[$axis] += substr_count($text, mb_strtolower($phrase));
            }
        }

        $length = sqrt(array_sum(array_map(fn (float $value) => $value * $value, $vector)));

        return array_map(fn (float $value) => $value / $length, $vector);
    }
}
