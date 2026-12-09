<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\Sources\BookmarkSource;
use Booksmart\Contracts\Sources\SourceEntry;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;

/**
 * The data archive Instagram gives a Member ("Download your information",
 * JSON format): its ZIP, or its `saved_posts.json` or `liked_posts.json`
 * file (under `your_instagram_activity/saved/` and `.../likes/`) uploaded
 * alone.
 *
 * `saved_posts.json` lists `saved_saved_media`, `liked_posts.json` lists
 * `likes_media_likes`; each item holds the post's address as an `href`, in
 * `string_map_data` (saved) or `string_list_data` (liked). The archive has
 * no captions, so each post is an entry by its address alone, once.
 */
final readonly class InstagramArchiveSource implements BookmarkSource
{
    private const string FILE_NAMES = '/^(saved_posts|liked_posts)(_\d+)?\.json$/';

    private const array LISTS = ['saved_saved_media', 'likes_media_likes'];

    public function id(): string
    {
        return 'instagram-archive';
    }

    public function name(): string
    {
        return 'Instagram data archive (.zip, saved_posts.json or liked_posts.json)';
    }

    public function entries(SourceFile $file): iterable
    {
        $files = ArchiveFiles::matching($file, self::FILE_NAMES) ?? throw $this->unreadable($file);
        $addresses = [];

        foreach ($files as $contents) {
            foreach ($this->hrefs($contents) ?? throw $this->unreadable($file) as $href) {
                $address = PostAddress::instagram($href);

                if ($address !== null) {
                    $addresses[$address->url] = true;
                }
            }
        }

        foreach (array_keys($addresses) as $url) {
            yield new SourceEntry($url);
        }
    }

    /**
     * Every `href` of the file's saved or liked items, or null when it is
     * not one of those files.
     *
     * @return ?list<string>
     */
    private function hrefs(string $contents): ?array
    {
        $data = json_decode($contents, true);
        $lists = is_array($data) ? array_intersect_key($data, array_flip(self::LISTS)) : [];

        if ($lists === []) {
            return null;
        }

        $hrefs = [];

        foreach ($lists as $items) {
            foreach (is_array($items) ? $items : [] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $values = [
                    ...(is_array($item['string_map_data'] ?? null) ? array_values($item['string_map_data']) : []),
                    ...(is_array($item['string_list_data'] ?? null) ? $item['string_list_data'] : []),
                ];

                foreach ($values as $value) {
                    if (is_array($value) && is_string($value['href'] ?? null)) {
                        $hrefs[] = $value['href'];
                    }
                }
            }
        }

        return $hrefs;
    }

    private function unreadable(SourceFile $file): SourceUnreadable
    {
        return new SourceUnreadable("{$file->name} is not an Instagram data archive (the .zip file Instagram gave you in JSON format, or its saved_posts.json or liked_posts.json file).");
    }
}
