<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Identity\CurrentWorkspace;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\Eventually;
use Tests\Support\ReverbServer;

test('a Member Captures a URL and watches the Bookmark move to Ready without reloading', function () {
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(
        file_get_contents(base_path('tests/Fixtures/articles/slow-web.html')),
        200,
        ['Content-Type' => 'text/html; charset=utf-8'],
    )]);
    DigestAgent::fake([[
        'summary' => 'Modern pages are heavy and distracting; lighter pages age better.',
        'key_points' => ['Page weight is a choice'],
        'suggested_tags' => ['web performance'],
        'content_type' => 'article',
        'estimated_minutes' => 4,
    ]]);
    // Processing waits in the queue until the worker below runs it.
    config(['queue.default' => 'database']);
    $reverb = ReverbServer::start();
    $this->actingAs(User::factory()->create());
    $channel = 'private-workspace.'.app(CurrentWorkspace::class)->id()->value;

    try {
        $page = visit('/bookmarks')
            ->fill('url', 'https://fieldnotes.example/2026/03/slow-web')
            ->press('Capture');
        Eventually::see($page, 'Pending')
            ->assertDontSee('Modern pages are heavy and distracting');

        // Wait until the page listens to its Workspace channel (slow while the whole suite runs).
        $deadline = microtime(true) + 30;
        while (! $reverb->isOccupied($channel) && microtime(true) < $deadline) {
            $page->wait(0.1);
        }
        expect($reverb->isOccupied($channel))->toBeTrue();

        // Processing steps, and the broadcasts of each change (like Horizon does).
        $this->artisan('queue:work', ['--queue' => 'broadcasts,default', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

        Eventually::see($page, 'Modern pages are heavy and distracting; lighter pages age better.')
            ->assertSee('Ready')
            ->assertSee('The case for a slower web')
            ->assertSee('Modern pages are heavy and distracting; lighter pages age better.')
            ->assertNoJavaScriptErrors();
    } finally {
        $reverb->stop();
    }
});
