<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Ingestion\ExtractedContent;
use DateTimeImmutable;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * What a post's HTML tells: its text, author, date, language and image.
 *
 * Reads the embed HTML of X and Instagram oEmbed answers (a
 * `blockquote.twitter-tweet` or `blockquote.instagram-media`) and, for
 * Provided Content, the post's page as the browser extension saw it (the
 * post's text element, else its `og:` metadata).
 */
final readonly class Post
{
    private const int TITLE_LENGTH = 100;

    private function __construct(
        public string $text,
        public ?string $author = null,
        public ?DateTimeImmutable $publishedAt = null,
        public ?string $language = null,
        public ?string $imageUrl = null,
    ) {}

    /**
     * The post in the HTML, or null when the HTML holds no post text.
     */
    public static function fromHtml(string $html, ?string $author = null): ?self
    {
        $document = HTMLDocument::createFromString(
            str_contains(strtolower(substr($html, 0, 512)), '<html') ? $html : '<!DOCTYPE html><html><body>'.$html.'</body></html>',
            LIBXML_NOERROR,
            'UTF-8',
        );

        $post = self::fromXEmbed($document, $author)
            ?? self::fromInstagramEmbed($document, $author)
            ?? self::fromPage($document, $author);

        return $post === null || $post->text === '' ? null : $post;
    }

    public function content(string $platform): ExtractedContent
    {
        $firstLine = trim(strtok($this->text, "\n") ?: $this->text);
        $title = mb_strlen($firstLine) > self::TITLE_LENGTH ? rtrim(mb_substr($firstLine, 0, self::TITLE_LENGTH - 1)).'…' : $firstLine;

        return new ExtractedContent(
            contentType: ContentType::Post,
            title: $title !== '' ? $title : "Post on {$platform}",
            content: $this->text,
            author: $this->author,
            publishedAt: $this->publishedAt,
            language: $this->language,
            imageUrl: $this->imageUrl,
        );
    }

    /**
     * `<blockquote class="twitter-tweet"><p lang="en">text</p>&mdash; Name (@user) <a>March 21, 2006</a></blockquote>`
     */
    private static function fromXEmbed(HTMLDocument $document, ?string $author): ?self
    {
        $quote = $document->querySelector('blockquote.twitter-tweet');
        $paragraph = $quote?->querySelector('p');

        if ($quote === null || $paragraph === null) {
            return null;
        }

        $dateLink = null;

        for ($child = $quote->firstElementChild; $child !== null; $child = $child->nextElementSibling) {
            if ($child->localName === 'a') {
                $dateLink = $child;
            }
        }

        $date = $dateLink === null ? null : self::date(trim((string) $dateLink->textContent), '!F j, Y');

        if ($author === null && preg_match('/\(@([A-Za-z0-9_]{1,15})\)/', (string) $quote->textContent, $matches) === 1) {
            $author = $matches[1];
        }

        return new self(self::text($paragraph), $author, $date, self::language($paragraph->getAttribute('lang')));
    }

    /**
     * `<blockquote class="instagram-media">`: the caption paragraphs, then
     * "A post shared by Name (@user)" with an optional `<time datetime>`.
     */
    private static function fromInstagramEmbed(HTMLDocument $document, ?string $author): ?self
    {
        $quote = $document->querySelector('blockquote.instagram-media');

        if ($quote === null) {
            return null;
        }

        $caption = [];

        foreach ($quote->querySelectorAll('p') as $paragraph) {
            $text = self::text($paragraph);

            if (str_starts_with($text, 'A post shared by')) {
                if ($author === null && preg_match('/\(@([A-Za-z0-9_.]{1,30})\)/', $text, $matches) === 1) {
                    $author = $matches[1];
                }

                continue;
            }

            if ($text !== '') {
                $caption[] = $text;
            }
        }

        $time = $quote->querySelector('time[datetime]');

        return new self(implode("\n\n", $caption), $author, $time === null ? null : self::date((string) $time->getAttribute('datetime')));
    }

    /**
     * A post page sent by the browser extension: X's post text element, else
     * the page's `og:description`.
     */
    private static function fromPage(HTMLDocument $document, ?string $author): ?self
    {
        $tweetText = $document->querySelector('[data-testid="tweetText"]');
        $text = $tweetText !== null ? self::text($tweetText) : self::squeeze(self::meta($document, 'og:description') ?? self::meta($document, 'description') ?? '');

        if ($text === '') {
            return null;
        }

        return new self(
            $text,
            $author,
            self::date(self::meta($document, 'article:published_time') ?? ''),
            self::language($tweetText?->getAttribute('lang') ?? $document->documentElement?->getAttribute('lang')),
            self::meta($document, 'og:image'),
        );
    }

    /**
     * The element's text, with its line breaks and without blank runs.
     */
    private static function text(Element $element): string
    {
        $element = $element->cloneNode(true);
        assert($element instanceof Element);

        foreach ($element->querySelectorAll('script, style, template') as $code) {
            $code->remove();
        }

        foreach ($element->querySelectorAll('br') as $break) {
            $break->replaceWith("\n");
        }

        return self::squeeze((string) $element->textContent);
    }

    private static function squeeze(string $text): string
    {
        $lines = array_map(fn (string $line) => trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $line)), explode("\n", $text));

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    private static function meta(HTMLDocument $document, string $name): ?string
    {
        foreach ($document->querySelectorAll('meta[property], meta[name]') as $meta) {
            if (strtolower((string) ($meta->getAttribute('property') ?? $meta->getAttribute('name'))) === $name) {
                $content = trim((string) $meta->getAttribute('content'));

                return $content === '' ? null : $content;
            }
        }

        return null;
    }

    private static function date(string $value, ?string $format = null): ?DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }

        try {
            $date = $format === null ? new DateTimeImmutable($value) : DateTimeImmutable::createFromFormat($format, $value);
        } catch (\Exception) {
            return null;
        }

        return $date === false ? null : $date;
    }

    private static function language(?string $code): ?string
    {
        $code = strtolower(trim((string) $code));

        // Two-letter codes only: X marks undetermined text "und" and emoji "zxx".
        return preg_match('/^([a-z]{2})(?:[-_]|$)/', $code, $matches) === 1 ? $matches[1] : null;
    }
}
