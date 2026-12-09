<?php

namespace App\Enrichment\Domain;

/**
 * A rough guess of a text's language from its most common short words, for
 * the languages Booksmart can tell apart this way. It answers only when the
 * evidence is clear; otherwise it says nothing, so that a Guardrail built
 * on it never Flags on a hunch.
 */
final class LanguageGuess
{
    private const int MIN_HITS = 3;

    /**
     * Frequent function words of each language (ISO 639-1); words shared by
     * two of these languages are left out.
     */
    private const array STOPWORDS = [
        'en' => ['the', 'and', 'of', 'to', 'is', 'that', 'it', 'for', 'with', 'are', 'on', 'this', 'by', 'from', 'be', 'or', 'how', 'your', 'when', 'what', 'which', 'their', 'into', 'should', 'need', 'has', 'have', 'was'],
        'it' => ['il', 'gli', 'della', 'delle', 'degli', 'che', 'è', 'per', 'sono', 'non', 'nel', 'nella', 'come', 'più', 'anche', 'questo', 'alla', 'dei', 'ogni', 'tra', 'ma', 'si', 'i'],
        'es' => ['el', 'los', 'las', 'que', 'es', 'por', 'más', 'pero', 'sus', 'está', 'son', 'muy', 'también', 'y', 'al', 'se', 'su'],
        'fr' => ['le', 'les', 'des', 'est', 'et', 'une', 'du', 'dans', 'pour', 'qui', 'sur', 'pas', 'au', 'avec', 'sont', 'plus', 'ce', 'cette', 'aux', 'mais', 'leur', 'être', 'chaque', 'ou'],
        'de' => ['der', 'die', 'das', 'und', 'ist', 'nicht', 'mit', 'den', 'ein', 'eine', 'zu', 'auf', 'für', 'von', 'sich', 'dem', 'auch', 'werden', 'wie', 'oder', 'sind', 'bei', 'nach', 'jede', 'wird'],
        'pt' => ['os', 'as', 'não', 'uma', 'com', 'mais', 'são', 'mas', 'pelo', 'pela', 'também', 'seu', 'sua', 'muito', 'ao', 'aos', 'das', 'dos', 'em', 'um', 'é'],
        'nl' => ['het', 'een', 'van', 'en', 'niet', 'met', 'zijn', 'voor', 'op', 'dat', 'ook', 'aan', 'bij', 'wordt', 'naar', 'maar', 'deze', 'je', 'hun', 'elke', 'tussen', 'worden', 'heeft', 'dit', 'wat'],
    ];

    /**
     * Whether a guess can be made for this language at all.
     */
    public static function knows(string $language): bool
    {
        return array_key_exists(self::code($language), self::STOPWORDS);
    }

    /**
     * The language the text is clearly written in, or null when it is too
     * short or the evidence is mixed.
     */
    public static function of(string $text): ?string
    {
        preg_match_all('/\p{L}+/u', mb_strtolower($text), $matches);
        $words = $matches[0];

        $scores = [];

        foreach (self::STOPWORDS as $language => $stopwords) {
            $scores[$language] = count(array_intersect($words, $stopwords));
        }

        arsort($scores);
        [$best, $second] = array_slice(array_values($scores), 0, 2);

        if ($best < self::MIN_HITS || $best < 2 * $second) {
            return null;
        }

        return (string) array_key_first($scores);
    }

    private static function code(string $language): string
    {
        return strtolower(substr($language, 0, 2));
    }
}
