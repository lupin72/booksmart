<?php

namespace App\Enrichment\Domain;

use InvalidArgumentException;

/**
 * Splits Content too long for one model call into consecutive parts of at
 * most a given length, cutting between paragraphs (lines) when it can, then between
 * sentences, and only inside a sentence that is longer than a part.
 */
final class ContentParts
{
    /**
     * @return list<string>
     */
    public static function split(string $content, int $maxCharacters): array
    {
        if ($maxCharacters < 1) {
            throw new InvalidArgumentException('A part must hold at least one character.');
        }

        $parts = [];
        $current = '';

        foreach (self::pieces(trim($content), $maxCharacters) as [$piece, $separator]) {
            $candidate = $current === '' ? $piece : $current.$separator.$piece;

            if (mb_strlen($candidate) <= $maxCharacters) {
                $current = $candidate;

                continue;
            }

            $parts[] = $current;
            $current = $piece;
        }

        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    /**
     * Paragraphs, or the sentences (or slices) of a paragraph longer than a
     * part, each with the separator that joins it to the previous piece.
     *
     * @param  int<1, max>  $max
     * @return list<array{string, string}>
     */
    private static function pieces(string $content, int $max): array
    {
        $pieces = [];

        foreach (preg_split('/\s*\n\s*/u', $content) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            if (mb_strlen($paragraph) <= $max) {
                $pieces[] = [$paragraph, "\n\n"];

                continue;
            }

            $separator = "\n\n";

            foreach (preg_split('/(?<=[.!?…])\s+/u', $paragraph) ?: [] as $sentence) {
                foreach (mb_str_split($sentence, $max) as $slice) {
                    $pieces[] = [$slice, $separator];
                    $separator = ''; // the rest of a sentence cut in slices
                }

                $separator = ' ';
            }
        }

        return $pieces;
    }
}
