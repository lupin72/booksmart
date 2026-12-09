<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\Http\FetchFailed;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractedContent;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;
use Booksmart\Contracts\Plugins\PluginSettings;

/**
 * Instagram posts and reels, read from Meta's Instagram oEmbed endpoint with
 * the Workspace's Meta access token (ADR-0010: no scraping). Without a token
 * nothing is fetched and the Bookmark Fails with a reason pointing to the
 * browser extension, whose Provided Content is read instead of fetching.
 */
final readonly class InstagramPostExtractor implements ContentExtractor
{
    public const string NO_TOKEN = 'Instagram posts are read with a Meta access token, which this Workspace has not set (Settings → Plugins → X and Instagram posts). Save the post with the Booksmart browser extension, or Import your Instagram data archive.';

    public const string UNAVAILABLE = 'Instagram does not share this post through oEmbed (it may be deleted, private, or have no caption), or refused the Meta access token. Save the post with the Booksmart browser extension.';

    /**
     * @param  string  $graphVersion  the Meta Graph API version, e.g. "v23.0" (config booksmart-social.meta_graph_version)
     */
    public function __construct(private GuardedHttpClient $http, private PluginSettings $settings, private string $graphVersion) {}

    public function priority(): int
    {
        return 20;
    }

    public function claims(ExtractionRequest $request): bool
    {
        return PostAddress::instagram($request->url) !== null;
    }

    public function extract(ExtractionRequest $request): ExtractedContent
    {
        if ($request->providedContent !== null) {
            return (Post::fromHtml($request->providedContent) ?? throw new ExtractionFailed(self::UNAVAILABLE))->content('Instagram');
        }

        $token = trim($this->settings->forWorkspace($request->workspaceId)[SocialPlugin::INSTAGRAM_TOKEN] ?? '');

        if ($token === '') {
            throw new ExtractionFailed(self::NO_TOKEN);
        }

        $address = PostAddress::instagram($request->url) ?? throw new ExtractionFailed(self::UNAVAILABLE);

        try {
            $response = $this->http->get("https://graph.facebook.com/{$this->graphVersion}/instagram_oembed?".http_build_query([
                'url' => $address->url,
                'access_token' => $token,
                'omitscript' => 'true',
            ]));
        } catch (FetchFailed) {
            // The message may hold the address, and so the token: never pass it on.
            throw new ExtractionFailed(self::UNAVAILABLE);
        }

        $embed = json_decode($response->body, true);

        if (! is_array($embed) || ! is_string($embed['html'] ?? null)) {
            throw new ExtractionFailed(self::UNAVAILABLE);
        }

        return (Post::fromHtml($embed['html']) ?? throw new ExtractionFailed(self::UNAVAILABLE))->content('Instagram');
    }
}
