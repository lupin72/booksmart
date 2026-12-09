<?php

namespace App\Enrichment\Domain;

/**
 * The languages a Workspace Language can be (ISO 639-1).
 */
final class WorkspaceLanguages
{
    public const array CODES = [
        'ar', 'ca', 'cs', 'da', 'de', 'el', 'en', 'es', 'fi', 'fr', 'he', 'hi', 'hu', 'id',
        'it', 'ja', 'ko', 'nl', 'no', 'pl', 'pt', 'ro', 'ru', 'sv', 'th', 'tr', 'uk', 'vi', 'zh',
    ];

    public static function supports(string $code): bool
    {
        return in_array($code, self::CODES, true);
    }
}
