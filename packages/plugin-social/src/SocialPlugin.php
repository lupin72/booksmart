<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\Plugins\Extensions;
use Booksmart\Contracts\Plugins\Plugin;
use Booksmart\Contracts\Plugins\Setting;

/**
 * X and Instagram posts (ADR-0010: no scraping). Post URLs are read from the
 * platforms' oEmbed endpoints (X: public; Instagram: needs a Meta access
 * token), and the data archives Members download from each platform are
 * Imported through a BookmarkSource per platform.
 */
final class SocialPlugin implements Plugin
{
    public const string INSTAGRAM_TOKEN = 'instagram_access_token';

    public function id(): string
    {
        return 'social';
    }

    public function name(): string
    {
        return 'X and Instagram posts';
    }

    public function description(): string
    {
        return 'Reads X and Instagram post addresses through their oEmbed endpoints, and Imports the liked, bookmarked and saved posts of your X and Instagram data archives.';
    }

    public function settings(): array
    {
        return [
            Setting::secret(
                self::INSTAGRAM_TOKEN,
                'Meta access token for Instagram',
                'An app access token ("app id|client token") of a Meta app with the Meta oEmbed Read feature. Without it, Instagram posts can be saved only with the browser extension.',
            ),
        ];
    }

    public function extensions(): Extensions
    {
        return new Extensions(
            contentExtractors: [XPostExtractor::class, InstagramPostExtractor::class],
            bookmarkSources: [XArchiveSource::class, InstagramArchiveSource::class],
        );
    }
}
