<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ArticlePage;
use Tests\Support\ConceptEmbeddings;
use Tests\Support\WorkspaceFixture;

beforeEach(function () {
    DigestAgent::fake(fn () => [
        'summary' => 'Notes from a page the Member saved.',
        'key_points' => ['One point', 'Another point'],
        'suggested_tags' => ['saved', 'notes', 'reading'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]);

    ConceptEmbeddings::fake([
        'speed' => ['faster', 'quicker', 'page weight', 'heavier', 'load time', 'megabytes'],
        'bread' => ['sourdough', 'loaf', 'flour', 'oven', 'starter'],
        'sleep' => ['insomnia', 'rest', 'circadian', 'melatonin', 'nap'],
    ]);
});

const SLOW_WEB = [
    'Every year the median page weight grows. Pages that used to be a few hundred kilobytes now ship many megabytes of scripts.',
    'A heavier page means a longer load time for everyone, and the cost falls hardest on readers with old phones and slow networks.',
    'Set a budget for page weight and treat it as the number that matters.',
];

const SOURDOUGH = [
    'A sourdough loaf needs only flour, water, salt and a lively starter.',
    'Feed the starter the night before, shape the loaf in the morning and bake it in a very hot oven.',
    'Patience matters more than any recipe: the dough tells you when it is ready.',
];

test('a query that matches the meaning but not the words finds the Bookmark', function () {
    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', SLOW_WEB);
    ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', SOURDOUGH);

    $this->get(route('search', ['q' => 'how can my site become quicker']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('search')
            ->where('query', 'how can my site become quicker')
            ->where('results.0.title', 'The case for a slower web')
            ->where('results.0.url', 'https://fieldnotes.example/slow-web')
        );
});

test('Bookmarks that are neither close in meaning nor share a word are not returned', function () {
    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', SLOW_WEB);
    ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', SOURDOUGH);

    $this->get(route('search', ['q' => 'how can my site become quicker']))
        ->assertInertia(fn (Assert $page) => $page->has('results', 1)->where('results.0.title', 'The case for a slower web'));

    $this->get(route('search', ['q' => 'trouble with insomnia']))
        ->assertInertia(fn (Assert $page) => $page->has('results', 0));
});

test('a query with an exact rare term finds the Bookmark that contains it', function () {
    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', [
        ...SLOW_WEB,
        'Marta Lindqvist measured the pages with the WPT-9 harness before and after.',
    ]);
    ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', SOURDOUGH);
    ArticlePage::capture('https://sleep.example/naps', 'In praise of the afternoon nap', [
        'A short nap restores attention better than coffee.',
        'Keep it under twenty minutes so you do not wake up groggy.',
    ]);

    foreach (['Lindqvist', 'WPT-9'] as $term) {
        $this->get(route('search', ['q' => $term]))->assertInertia(fn (Assert $page) => $page
            ->where('results.0.title', 'The case for a slower web')
            ->where('results.0.chunk', fn (string $chunk) => str_contains($chunk, 'Marta Lindqvist measured the pages'))
        );
    }
});

test('a match deep inside long Content returns that passage as the best Chunk', function () {
    $filler = array_map(
        fn (int $i) => "Paragraph {$i} wanders through the history of the printing press, the guilds of the type founders and the paper mills along the river.",
        range(1, 60),
    );
    $passage = 'Halfway through, the speaker admits that insomnia shaped the whole project: she wrote it between three and five in the morning.';
    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://talks.example/printing', 'A long talk about printing', [...array_slice($filler, 0, 40), $passage, ...array_slice($filler, 40)]);

    $this->get(route('search', ['q' => 'trouble getting any rest at night']))->assertInertia(fn (Assert $page) => $page
        ->where('results.0.title', 'A long talk about printing')
        ->where('results.0.chunk', fn (string $chunk) => str_contains($chunk, $passage) && ! str_contains($chunk, 'Paragraph 1 wanders'))
    );
});

test("Search never returns another Workspace's Bookmarks", function () {
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner);
    ArticlePage::capture('https://secret.example/lindqvist-plan', 'The Lindqvist plan for faster pages', SLOW_WEB);
    $other->remember('The Lindqvist plan for faster pages', 'https://secret.example/lindqvist-plan', 'Every year the median page weight grows');

    $this->actingAs(User::factory()->create());
    ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', SOURDOUGH);

    foreach (['Lindqvist', 'faster pages', 'page weight and load time'] as $query) {
        $response = $this->get(route('search', ['q' => $query]));

        $response->assertInertia(fn (Assert $page) => $page->where('results', fn ($results) => collect($results)->every(
            fn (array $result) => $result['title'] === 'Baking your first sourdough',
        )));
        expect($response)->toHideWorkspace($other);
    }
});

test('an empty query shows the Search page without results', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('search'))->assertInertia(fn (Assert $page) => $page
        ->component('search')
        ->where('query', '')
        ->where('results', [])
    );
});
