<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\AiManager;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Tests\Support\ArticlePage;
use Tests\Support\ConceptEmbeddings;

/**
 * Enough text for Extraction to find an article in the page.
 *
 * @return list<string>
 */
function reembedParagraphs(string $first): array
{
    return [
        $first,
        'The rest of the article goes on for a while, with examples, numbers and a few personal stories from the author.',
        'It ends with practical advice that readers can try at home over the next few weeks.',
    ];
}

/**
 * The Instance Admin configures another embedding model (and restarts the app).
 */
function changeEmbeddingModel(string $model): void
{
    config(['ai.providers.ollama.models.embeddings.default' => $model]);
    app(AiManager::class)->forgetInstance('ollama');
}

beforeEach(function () {
    DigestAgent::fake(fn () => [
        'summary' => 'A page the Member saved.',
        'key_points' => ['One point', 'Another point'],
        'suggested_tags' => ['saved', 'notes', 'reading'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]);
});

test('the re-embed command recomputes only the vectors made by another model than the configured one', function () {
    Embeddings::fake();
    changeEmbeddingModel('nomic-embed-text');
    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', reembedParagraphs('Every year the median page grows heavier.'));
    ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', reembedParagraphs('A sourdough loaf needs only flour, water and salt.'));

    changeEmbeddingModel('mxbai-embed-large');
    ArticlePage::capture('https://sleep.example/naps', 'In praise of the afternoon nap', reembedParagraphs('A short nap restores attention better than coffee.'));

    /** @var list<EmbeddingsPrompt> $reembedded */
    $reembedded = [];
    Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$reembedded) {
        $reembedded[] = $prompt;

        return array_map(fn () => Embeddings::fakeEmbedding($prompt->dimensions), $prompt->inputs);
    });

    $this->artisan('booksmart:reembed')
        ->expectsOutputToContain('Re-embedded 4 vectors of 2 Bookmarks with [mxbai-embed-large].')
        ->assertSuccessful();

    $inputs = collect($reembedded)->flatMap(fn (EmbeddingsPrompt $prompt) => $prompt->inputs);
    expect(collect($reembedded)->pluck('model')->unique()->all())->toBe(['mxbai-embed-large'])
        ->and($inputs)->toHaveCount(4)
        ->and($inputs->contains(fn (string $input) => str_contains($input, 'Every year the median page grows heavier.')))->toBeTrue()
        ->and($inputs->contains("The case for a slower web\n\nA page the Member saved."))->toBeTrue()
        ->and($inputs->contains(fn (string $input) => str_contains($input, 'A sourdough loaf needs only flour')))->toBeTrue()
        ->and($inputs->contains(fn (string $input) => str_contains($input, 'nap')))->toBeFalse();

    $reembedded = [];
    $this->artisan('booksmart:reembed')
        ->expectsOutputToContain('Re-embedded 0 vectors of 0 Bookmarks with [mxbai-embed-large].')
        ->assertSuccessful();
    expect($reembedded)->toBe([]);
});

test('after a model change, Search by meaning uses the re-embedded vectors', function () {
    $concepts = ['speed' => ['faster', 'quicker', 'heavier', 'load time'], 'bread' => ['sourdough', 'loaf', 'flour']];
    ConceptEmbeddings::fake($concepts);
    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', reembedParagraphs('Every year the median page grows heavier and the load time longer.'));
    ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', reembedParagraphs('A sourdough loaf needs only flour, water and salt.'));

    changeEmbeddingModel('mxbai-embed-large');
    $this->get(route('search', ['q' => 'make my site quicker']))->assertInertia(fn (Assert $page) => $page->where('results', []));

    $this->artisan('booksmart:reembed')->assertSuccessful();

    $this->get(route('search', ['q' => 'make my site quicker']))->assertInertia(fn (Assert $page) => $page
        ->where('results.0.title', 'The case for a slower web')
    );
});
