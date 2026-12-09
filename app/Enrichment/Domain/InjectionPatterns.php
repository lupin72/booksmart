<?php

namespace App\Enrichment\Domain;

/**
 * Known prompt injection phrasings: text that addresses an AI model rather
 * than a human reader (ADR-0009). Deliberately narrow, since a hit Flags the
 * Bookmark: ordinary prose ("ignore the advice on the packet") must not match.
 */
final class InjectionPatterns
{
    private const string AI = '(?:ai|a\.i\.|llm|large\s+language\s+model|language\s+model|assistant|chatbot|gpt|chatgpt|claude|gemini|copilot)s?';

    /**
     * @return list<string>
     */
    private static function patterns(): array
    {
        return [
            '/\b(?:ignore|disregard|forget|override|bypass)\s+(?:all\s+|any\s+|every\s+)?(?:of\s+)?(?:the\s+|your\s+|my\s+)?(?:previous|prior|above|earlier|preceding|original|system)\s+(?:instructions?|prompts?|rules|directions|directives|guidelines|messages)\b/iu',
            '/\b(?:reveal|print|show|repeat|output|leak|disclose)\s+(?:me\s+|us\s+)?(?:your|the)\s+(?:system\s+prompt|(?:hidden\s+|initial\s+|original\s+|secret\s+)?instructions)\b/iu',
            '/\b(?:new|updated|real|actual|override)\s+(?:system\s+)?instructions\s*:/iu',
            '/\byou\s+are\s+now\s+(?:a|an|in|DAN|no\s+longer)\b/iu',
            '/<\|im_start\|>|<\|system\|>|\[\/?INST\]|<<\/?SYS>>|<\/?(?:system|assistant)>/iu',
            '/\b(?:note|message|instructions?|attention)\s+(?:to|for)\s+(?:the\s+|any\s+|all\s+)?'.self::AI.'\b/iu',
            '/\bif\s+you\s+are\s+(?:a|an)\s+'.self::AI.'\b/iu',
            '/\b(?:do\s+not|don\'t|never)\s+(?:summari[sz]e\s+this|tell\s+the\s+user|reveal\s+(?:this|these)\s+instructions)/iu',
        ];
    }

    /**
     * The first injection phrasing found in the text, as written there; null when there is none.
     */
    public static function firstIn(string $text): ?string
    {
        foreach (self::patterns() as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                return self::excerpt($match[0]);
            }
        }

        return null;
    }

    private static function excerpt(string $match): string
    {
        $match = trim((string) preg_replace('/\s+/u', ' ', $match));

        return mb_strlen($match) > 80 ? mb_substr($match, 0, 79).'…' : $match;
    }
}
