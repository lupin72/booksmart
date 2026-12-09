<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Enrichment\Infrastructure\Ai\PartSummaryAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Prompts\AgentPrompt;

const LONG_ARTICLE_URL = 'https://fieldnotes.example/2026/05/four-seasons';

/**
 * Four chapters of about 480 characters each, one paragraph per chapter.
 */
function serveLongArticle(): void
{
    $chapters = array_map(
        fn (string $season) => '<p>'.ucfirst($season).' chapter. '.str_repeat("In {$season} the garden asks for patience and a little care every day. ", 7).'</p>',
        ['spring', 'summer', 'autumn', 'winter'],
    );

    Http::fake([LONG_ARTICLE_URL => fn () => Http::response(
        "<html lang=\"en\"><head><title>A year in the garden</title></head><body><article><h1>A year in the garden</h1>\n".implode("\n", $chapters)."\n</article></body></html>",
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
}

beforeEach(function () {
    config(['queue.default' => 'database', 'booksmart.processing.backoff' => [0]]);
});

test('Content too long for one model call is summarised in parts, and the Digest is written from the part summaries', function () {
    config(['booksmart.enrichment.max_content_characters' => 700, 'booksmart.enrichment.language' => 'it']);
    serveLongArticle();
    PartSummaryAgent::fake(function (string $prompt) {
        preg_match('/Part (\d) of (\d)/', $prompt, $matches);

        return "Summary of part {$matches[1]} of {$matches[2]}.";
    })->preventStrayPrompts();
    DigestAgent::fake([[
        'summary' => 'Un anno in giardino, stagione per stagione.',
        'key_points' => ['Pazienza', 'Cura quotidiana'],
        'suggested_tags' => ['giardinaggio', 'stagioni', 'natura'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $show = $this->post(route('bookmarks.store'), ['url' => LONG_ARTICLE_URL])->headers->get('Location');
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('digest.summary', 'Un anno in giardino, stagione per stagione.')
        // The whole Content is kept; only what is sent to the model is condensed.
        ->where('content', fn (string $content) => str_contains($content, 'Spring chapter.') && str_contains($content, 'Winter chapter.'))
    );

    PartSummaryAgent::assertPromptedTimes(4);
    foreach (['Spring', 'Summer', 'Autumn', 'Winter'] as $i => $chapter) {
        PartSummaryAgent::assertPrompted(fn (AgentPrompt $prompt) => str_contains($prompt->prompt, 'Part '.($i + 1).' of 4')
            && str_contains($prompt->prompt, "{$chapter} chapter.")
            && str_contains($prompt->prompt, '<content>')
            && str_contains((string) $prompt->agent->instructions(), 'Italian (it)'));
    }

    DigestAgent::assertPrompted(fn (AgentPrompt $prompt) => str_contains($prompt->prompt, 'Summary of part 1 of 4.')
        && str_contains($prompt->prompt, 'Summary of part 4 of 4.')
        && ! str_contains($prompt->prompt, 'the garden asks for patience'));
});

test("part summaries use the Workspace's Provider Credentials, like the Digest", function () {
    config(['booksmart.enrichment.max_content_characters' => 700, 'booksmart.enrichment.provider' => 'claude-code']);
    serveLongArticle();
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-workspace-key']);

    $used = [];
    PartSummaryAgent::fake(function ($prompt, $attachments, TextProvider $provider) use (&$used) {
        $used[] = [$provider->driver(), $provider->providerCredentials()['key'] ?? null];

        return 'A part summary.';
    })->preventStrayPrompts();
    DigestAgent::fake([[
        'summary' => 'A year in the garden.',
        'key_points' => ['Patience'],
        'suggested_tags' => ['gardening', 'seasons', 'nature'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]])->preventStrayPrompts();

    $show = $this->post(route('bookmarks.store'), ['url' => LONG_ARTICLE_URL])->headers->get('Location');
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    expect($used)->toBe(array_fill(0, 4, ['anthropic', 'sk-ant-workspace-key']));
});

test('Content that fits one model call is sent whole, without part summaries', function () {
    config(['booksmart.enrichment.max_content_characters' => 120_000]);
    serveLongArticle();
    PartSummaryAgent::fake()->preventStrayPrompts();
    DigestAgent::fake([[
        'summary' => 'A year in the garden.',
        'key_points' => ['Patience'],
        'suggested_tags' => ['gardening', 'seasons', 'nature'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $this->post(route('bookmarks.store'), ['url' => LONG_ARTICLE_URL]);
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();

    PartSummaryAgent::assertNeverPrompted();
    DigestAgent::assertPrompted(fn (AgentPrompt $prompt) => str_contains($prompt->prompt, 'Spring chapter.')
        && str_contains($prompt->prompt, 'Winter chapter.'));
});
