<?php

namespace Booksmart\Plugins\ExportMarkdown;

/**
 * Booksmart tags as Obsidian tags: no spaces (they become dashes), only
 * letters, digits, "_", "-" and "/" (nesting), and never digits only.
 */
final class ObsidianTags
{
    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    public static function from(array $tags): array
    {
        $obsidian = [];

        foreach ($tags as $tag) {
            $tag = mb_strtolower(trim($tag));
            $tag = (string) preg_replace('/\s+/u', '-', $tag);
            $tag = (string) preg_replace('/[^\p{L}\p{N}_\/-]+/u', '', $tag);
            $tag = (string) preg_replace(['/-{2,}/', '#/{2,}#'], ['-', '/'], $tag);
            $tag = trim($tag, '-/');

            if ($tag === '') {
                continue;
            }

            if (preg_match('/^[\p{N}\/_-]+$/u', $tag) === 1) {
                $tag = 'tag-'.$tag;
            }

            $obsidian[$tag] = true;
        }

        return array_keys($obsidian);
    }
}
