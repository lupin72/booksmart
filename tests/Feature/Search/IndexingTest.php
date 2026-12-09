<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Tests\Support\ArticlePage;

const INDEXING_URL = 'https://fieldnotes.example/slow-web';

const INDEXING_PARAGRAPHS = [
    'Every year the median page weight grows, and the Lindqvist index of page bloat with it.',
    'A heavier page means a longer load time for everyone.',
];

beforeEach(function () {
    DigestAgent::fake(fn () => [
        'summary' => 'Pages keep getting heavier; the author argues for lighter ones.',
        'key_points' => ['Page weight is a choice', 'Set a budget'],
        'suggested_tags' => ['web performance', 'web design', 'reading'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]);
});

test('Processing indexes the Bookmark after Enriching: Ready means it can be found', function () {
    config(['queue.default' => 'database']);
    Embeddings::fake();
    $this->actingAs(User::factory()->create());
    ArticlePage::serve(INDEXING_URL, 'The case for a slower web', INDEXING_PARAGRAPHS);
    $show = (string) $this->post(route('bookmarks.store'), ['url' => INDEXING_URL])->headers->get('Location');

    $worker = fn () => $this->artisan('queue:work', ['--once' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();
    $worker(); // Extracting
    $worker(); // Enriching

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'indexing'));
    $this->get(route('search', ['q' => 'Lindqvist']))->assertInertia(fn (Assert $page) => $page->where('results', []));

    $worker(); // Indexing

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    $this->get(route('search', ['q' => 'Lindqvist']))->assertInertia(fn (Assert $page) => $page
        ->where('results.0.title', 'The case for a slower web')
        ->where('results.0.summary', 'Pages keep getting heavier; the author argues for lighter ones.')
    );
});

test('Chunks and the summary are embedded with the configured model, provider and dimensions', function () {
    config([
        'ai.default_for_embeddings' => 'ollama',
        'ai.providers.ollama.models.embeddings.default' => 'nomic-embed-text',
    ]);
    Embeddings::fake();
    $this->actingAs(User::factory()->create());

    ArticlePage::capture(INDEXING_URL, 'The case for a slower web', INDEXING_PARAGRAPHS);

    Embeddings::assertGenerated(fn (EmbeddingsPrompt $prompt) => $prompt->provider->driver() === 'ollama'
        && $prompt->model === 'nomic-embed-text'
        && $prompt->dimensions === 768
        && $prompt->contains('the Lindqvist index of page bloat')
        && $prompt->contains("The case for a slower web\n\nPages keep getting heavier"));
});

test('embedding calls are Usage of the indexing step', function () {
    Embeddings::fake();
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-workspace-key']);

    ArticlePage::capture(INDEXING_URL, 'The case for a slower web', INDEXING_PARAGRAPHS);

    $this->get(route('usage.index'))->assertInertia(fn (Assert $page) => $page
        ->where('steps', fn ($steps) => collect($steps)->contains(fn (array $step) => $step['step'] === 'indexing' && $step['calls'] === 1))
        ->where('providers', fn ($providers) => collect($providers)->contains(fn (array $provider) => $provider['provider'] === 'ollama' && $provider['model'] === 'nomic-embed-text'))
    );
});

test("with an OpenAI embedding model, the Workspace's OpenAI Provider Credentials pay for its embeddings", function () {
    config(['ai.default_for_embeddings' => 'openai', 'ai.providers.openai.models.embeddings.default' => 'text-embedding-3-small']);
    Embeddings::fake();
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'openai'), ['key' => 'sk-workspace-openai']);

    $show = ArticlePage::capture(INDEXING_URL, 'The case for a slower web', INDEXING_PARAGRAPHS);

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    Embeddings::assertGenerated(fn (EmbeddingsPrompt $prompt) => $prompt->provider->name() === 'workspace-openai'
        && $prompt->model === 'text-embedding-3-small');
});

test('on the SaaS, a Workspace without OpenAI Provider Credentials fails at Indexing; Retry indexes without Enriching again', function () {
    config([
        'booksmart.edition' => 'saas',
        'ai.default_for_embeddings' => 'openai',
        'ai.providers.openai.models.embeddings.default' => 'text-embedding-3-small',
    ]);
    Embeddings::fake();
    $this->actingAs(User::factory()->create());
    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => 'sk-ant-workspace-key']);

    $show = ArticlePage::capture(INDEXING_URL, 'The case for a slower web', INDEXING_PARAGRAPHS);

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'indexing')
        ->where('bookmark.processing.failureReason', 'This Workspace has no Provider Credentials for embeddings. An Owner can add an OpenAI key in Settings → AI providers.')
        ->where('digest.summary', 'Pages keep getting heavier; the author argues for lighter ones.')
    );
    Embeddings::assertNothingGenerated();

    $this->put(route('provider-credentials.update', 'openai'), ['key' => 'sk-workspace-openai']);
    $this->post($show.'/retry');

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    DigestAgent::assertPromptedTimes(1);
    $this->get(route('search', ['q' => 'Lindqvist']))->assertInertia(fn (Assert $page) => $page->where('results.0.title', 'The case for a slower web'));
});

test('Reprocess re-indexes the Bookmark: what the page no longer says is no longer found', function () {
    Embeddings::fake();
    $paragraphs = INDEXING_PARAGRAPHS;
    Http::fake([INDEXING_URL => function () use (&$paragraphs) {
        return Http::response('<html><body><article><h1>The case for a slower web</h1><p>'.implode('</p><p>', $paragraphs).'</p></article></body></html>', 200, ['Content-Type' => 'text/html']);
    }]);
    $this->actingAs(User::factory()->create());
    $show = (string) $this->post(route('bookmarks.store'), ['url' => INDEXING_URL])->headers->get('Location');

    $paragraphs = [
        'The author now measures pages with the Okonkwo method instead.',
        'A heavier page still means a longer load time for everyone.',
    ];
    $this->post($show.'/reprocess');

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bookmark.processing.state', 'ready'));
    $this->get(route('search', ['q' => 'Okonkwo']))->assertInertia(fn (Assert $page) => $page->where('results.0.title', 'The case for a slower web'));
    $this->get(route('search', ['q' => 'Lindqvist']))
        ->assertInertia(fn (Assert $page) => $page->where('results', fn ($results) => collect($results)->every(
            fn (array $result) => $result['chunk'] === null || ! str_contains($result['chunk'], 'Lindqvist'),
        )))
        ->assertDontSee('Lindqvist index of page bloat');
});
