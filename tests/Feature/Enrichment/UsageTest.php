<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Exceptions\RateLimitedException;
use Tests\Support\WorkspaceFixture;

const USAGE_ARTICLE_URL = 'https://fieldnotes.example/2026/03/slow-web';

beforeEach(function () {
    Http::fake([
        USAGE_ARTICLE_URL => fn () => Http::response(
            file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        ),
        'api.anthropic.com/*' => fn () => Http::response(anthropicDigestReply(inputTokens: 1830, outputTokens: 214)),
    ]);
});

/**
 * An Anthropic Messages API reply carrying a Digest and the tokens it reports.
 *
 * @return array<string, mixed>
 */
function anthropicDigestReply(int $inputTokens, int $outputTokens): array
{
    return [
        'id' => 'msg_01usage',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-5-20250929',
        'content' => [[
            'type' => 'tool_use',
            'id' => 'toolu_01usage',
            'name' => 'output_structured_data',
            'input' => [
                'summary' => 'Pages are getting heavier; the author argues for a lighter web.',
                'key_points' => ['Page weight is a choice', 'Attention is the real cost'],
                'suggested_tags' => ['web performance', 'web design', 'reading'],
                'content_type' => 'article',
                'estimated_minutes' => 4,
            ],
        ]],
        'stop_reason' => 'tool_use',
        'usage' => ['input_tokens' => $inputTokens, 'output_tokens' => $outputTokens],
    ];
}

/**
 * Captures the article as the acting user (it goes through Processing) and
 * returns the Bookmark's detail page URL.
 */
function captureForUsage(string $url = USAGE_ARTICLE_URL): string
{
    return (string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');
}

test('Enrichment records the tokens the provider reports, shown on the Usage page', function () {
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-workspace-key']);

    $show = captureForUsage();
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));

    $this->get(route('usage.index'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/usage')
        ->has('steps', 2)
        ->where('steps.0.step', 'enriching')
        ->where('steps.0.calls', 1)
        ->where('steps.0.inputTokens', 1830)
        ->where('steps.0.outputTokens', 214)
        ->where('steps.0.totalTokens', 2044)
        ->where('steps.1.step', 'indexing')
        ->where('steps.1.calls', 1)
        ->has('providers', 2)
        ->where('providers.0.provider', 'anthropic')
        ->where('providers.0.model', 'claude-sonnet-4-5-20250929')
        ->where('providers.0.totalTokens', 2044)
        ->where('providers.1.provider', 'ollama')
    );
});

test('the Usage page totals each month, and shows one month by step and provider', function () {
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-workspace-key']);

    $this->travelTo('2026-11-20 10:00:00');
    $show = captureForUsage();
    $this->post($show.'/reprocess');

    $this->travelTo('2026-12-03 09:00:00');
    $this->post($show.'/reprocess');

    $this->get(route('usage.index'))->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-12')
        ->has('months', 2)
        ->where('months.0.month', '2026-12')
        ->where('months.0.calls', 2)
        ->where('months.0.totalTokens', 2044)
        ->where('months.1.month', '2026-11')
        ->where('months.1.calls', 4)
        ->where('months.1.totalTokens', 4088)
        ->where('steps.0.calls', 1)
    );

    $this->get(route('usage.index', ['month' => '2026-11']))->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-11')
        ->where('steps.0.step', 'enriching')
        ->where('steps.0.calls', 2)
        ->where('steps.0.inputTokens', 3660)
        ->where('providers.0.calls', 2)
    );

    $this->get(route('usage.index', ['month' => '2026-10']))->assertInertia(fn (Assert $page) => $page
        ->has('months', 2)
        ->has('steps', 0)
        ->has('providers', 0)
    );
});

test("the Usage page never includes another Workspace's Usage", function () {
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner);
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-other-key']);
    captureForUsage();
    $this->post(captureForUsage().'/reprocess');

    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-workspace-key']);
    captureForUsage();

    $response = $this->get(route('usage.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('months.0.calls', 2)
        ->where('steps.0.calls', 1)
        ->where('providers.0.calls', 1)
    );
    expect($response)->toHideWorkspace($other);
});

test('a call that hits the rate limit is not Usage; the fallback provider that answers is', function () {
    config(['booksmart.enrichment.provider' => 'claude-code', 'booksmart.enrichment.fallback_provider' => 'anthropic']);
    DigestAgent::fake(fn ($prompt, $attachments, TextProvider $provider) => $provider->driver() === 'claude-code'
        ? throw RateLimitedException::forProvider('claude-code', 429)
        : anthropicDigestReply(0, 0)['content'][0]['input']);
    $this->actingAs(User::factory()->create());

    $show = captureForUsage();

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));

    $this->get(route('usage.index'))->assertInertia(fn (Assert $page) => $page
        ->has('providers', 2)
        ->where('providers.0.provider', 'anthropic')
        ->where('providers.0.calls', 1)
    );
});
