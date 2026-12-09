<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Identity\Infrastructure\SubscriptionTokenRejectedNotification;
use App\Models\User;
use BeyondCode\ClaudeCode\Exceptions\InvalidTokenException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Exceptions\RateLimitedException;

const PROVIDERS_ARTICLE_URL = 'https://fieldnotes.example/2026/03/slow-web';

beforeEach(function () {
    Http::fake([PROVIDERS_ARTICLE_URL => fn () => Http::response(
        file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
});

/**
 * @return array<string, mixed>
 */
function providersDigest(): array
{
    return [
        'summary' => 'Pages are getting heavier; the author argues for a lighter web.',
        'key_points' => ['Page weight is a choice', 'Attention is the real cost'],
        'suggested_tags' => ['web performance', 'web design', 'reading'],
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ];
}

/**
 * Captures the article as the acting user and returns the Bookmark's detail page URL.
 */
function captureArticle(): string
{
    return (string) test()->post(route('bookmarks.store'), ['url' => PROVIDERS_ARTICLE_URL])->headers->get('Location');
}

test("a Workspace's Provider Credentials are used for its Enrichment", function () {
    config(['booksmart.enrichment.provider' => 'anthropic']);
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-workspace-key']);

    $used = [];
    DigestAgent::fake(function ($prompt, $attachments, TextProvider $provider) use (&$used) {
        $used[] = [$provider->driver(), $provider->providerCredentials()['key'] ?? null];

        return providersDigest();
    })->preventStrayPrompts();

    $show = captureArticle();

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    expect($used)->toBe([['anthropic', 'sk-ant-workspace-key']]);
});

test('on the SaaS a Workspace without Provider Credentials fails Enrichment with a clear reason', function () {
    config(['booksmart.edition' => 'saas']);
    DigestAgent::fake([providersDigest()]);
    $this->actingAs(User::factory()->create());

    $show = captureArticle();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'enriching')
        ->where('bookmark.processing.failureReason', 'This Workspace has no Provider Credentials for Enrichment. An Owner can add an Anthropic or OpenAI key in Settings → AI providers.')
    );
    DigestAgent::assertNeverPrompted();
});

test("on the SaaS a Workspace's own key powers its Enrichment", function () {
    config(['booksmart.edition' => 'saas']);
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'openai'), ['key' => 'sk-openai-workspace-key']);

    $used = [];
    DigestAgent::fake(function ($prompt, $attachments, TextProvider $provider) use (&$used) {
        $used[] = [$provider->driver(), $provider->providerCredentials()['key'] ?? null];

        return providersDigest();
    });

    $show = captureArticle();

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    expect($used)->toBe([['openai', 'sk-openai-workspace-key']]);
});

test('a self-hosted installation can run Enrichment on the Claude subscription', function () {
    config(['booksmart.enrichment.provider' => 'claude-code', 'booksmart.enrichment.fallback_provider' => 'anthropic']);
    $this->actingAs(User::factory()->create());

    $used = [];
    DigestAgent::fake(function ($prompt, $attachments, TextProvider $provider) use (&$used) {
        $used[] = $provider->driver();

        return providersDigest();
    });

    $show = captureArticle();

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    expect($used)->toBe(['claude-code']);
});

test('when the subscription is rate limited, Enrichment falls back to the anthropic driver', function () {
    config(['booksmart.enrichment.provider' => 'claude-code', 'booksmart.enrichment.fallback_provider' => 'anthropic']);
    $this->actingAs(User::factory()->create());

    $used = [];
    DigestAgent::fake(function ($prompt, $attachments, TextProvider $provider) use (&$used) {
        $used[] = $provider->driver();

        if ($provider->driver() === 'claude-code') {
            throw RateLimitedException::forProvider('claude-code', 429);
        }

        return providersDigest();
    });

    $show = captureArticle();

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    expect($used)->toBe(['claude-code', 'anthropic']);
});

test('when the subscription is rate limited and no fallback is configured, the step Fails with a clear reason', function () {
    config(['booksmart.enrichment.provider' => 'claude-code', 'booksmart.enrichment.fallback_provider' => null]);
    $this->actingAs(User::factory()->create());
    DigestAgent::fake(fn () => throw RateLimitedException::forProvider('claude-code', 429));

    $show = captureArticle();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'enriching')
        ->where('bookmark.processing.failureReason', "The AI provider's usage limit was reached and no fallback provider is configured. Reprocess the Bookmark later.")
    );
});

test('a rejected subscription token notifies the Instance Admin and Fails the step', function () {
    Notification::fake();
    config(['booksmart.enrichment.provider' => 'claude-code', 'booksmart.enrichment.fallback_provider' => 'anthropic']);
    $admin = User::factory()->create();
    $admin->forceFill(['is_instance_admin' => true])->save();
    $member = User::factory()->create();
    $this->actingAs($member);

    $used = [];
    DigestAgent::fake(function ($prompt, $attachments, TextProvider $provider) use (&$used) {
        $used[] = $provider->driver();

        throw new InvalidTokenException('claude-code', 'OAuth token has expired.');
    });

    $show = captureArticle();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'enriching')
        ->where('bookmark.processing.failureReason', 'The Claude subscription token was rejected or has expired. The Instance Admin has been notified; Reprocess the Bookmark once it is renewed.')
    );
    expect($used)->toBe(['claude-code']);
    Notification::assertSentTo($admin, SubscriptionTokenRejectedNotification::class, fn (SubscriptionTokenRejectedNotification $notification) => str_contains(
        (string) $notification->toMail($admin)->render(),
        'claude setup-token',
    ));
    Notification::assertNotSentTo($member, SubscriptionTokenRejectedNotification::class);
});

test('the Instance Admin is not flooded when many Bookmarks hit a rejected token', function () {
    Notification::fake();
    config(['booksmart.enrichment.provider' => 'claude-code']);
    $admin = User::factory()->create();
    $admin->forceFill(['is_instance_admin' => true])->save();
    $this->actingAs($admin);
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(
        file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
    DigestAgent::fake(fn () => throw new InvalidTokenException('claude-code', 'OAuth token has expired.'));

    $this->post(route('bookmarks.store'), ['url' => 'https://fieldnotes.example/one']);
    $this->post(route('bookmarks.store'), ['url' => 'https://fieldnotes.example/two']);

    Notification::assertSentToTimes($admin, SubscriptionTokenRejectedNotification::class, 1);
});
