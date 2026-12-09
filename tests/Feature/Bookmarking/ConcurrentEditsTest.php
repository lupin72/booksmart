<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ArticlePage;

/*
| A Processing step loads the Bookmark, records its result and saves it. A
| Member may change the same Bookmark in between (another request, another
| process). These tests make the other change land exactly in that gap:
| right after the Bookmark was loaded, before it is saved.
*/

/**
 * Run $otherChange once, right after the next load of a Bookmark (its last
 * query reads the removed tags) that follows $arm() being called.
 *
 * @return Closure(): void the arm function
 */
function changeRightAfterTheNextBookmarkLoad(Closure $otherChange): Closure
{
    $armed = false;

    DB::listen(function (QueryExecuted $query) use (&$armed, $otherChange): void {
        if ($armed && str_starts_with($query->sql, 'select "name" from "bookmark_removed_tags"')) {
            $armed = false;
            $otherChange();
        }
    });

    return function () use (&$armed): void {
        $armed = true;
    };
}

test("a Member's tag, favourite, read state and Note made while a step saves are all kept", function () {
    config(['queue.default' => 'database']);
    $this->actingAs(User::factory()->create());
    $bookmarkId = '';

    $arm = changeRightAfterTheNextBookmarkLoad(function () use (&$bookmarkId): void {
        test()->post(route('bookmarks.tags.store', $bookmarkId), ['tag' => 'mine'])->assertRedirect();
        test()->put(route('bookmarks.favourite.store', $bookmarkId))->assertRedirect();
        test()->put(route('bookmarks.read.store', $bookmarkId))->assertRedirect();
        test()->put(route('bookmarks.note.update', $bookmarkId), ['note' => 'Written meanwhile.'])->assertRedirect();
    });

    // The Digest arrives; the step then saves the Bookmark with its result.
    DigestAgent::fake(function () use ($arm) {
        $arm();

        return [
            'summary' => 'Gardens in winter.',
            'key_points' => ['Prune roses'],
            'suggested_tags' => ['garden'],
            'content_type' => 'article',
            'estimated_minutes' => 2,
        ];
    });

    $show = ArticlePage::capture('https://garden.example/winter', 'Winter garden', ArticlePage::readableParagraphs('Roses want pruning in late winter.'));
    $bookmarkId = basename($show);
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.userTags', ['mine'])
        ->where('bookmark.tags', ['garden', 'mine'])
        ->where('bookmark.favourite', true)
        ->where('bookmark.read', true)
        ->where('bookmark.note', 'Written meanwhile.')
    );
});

test('Processing results saved while a Member edits are kept', function () {
    config(['queue.default' => 'database']);
    DigestAgent::fake([[
        'summary' => 'Gardens in winter.',
        'key_points' => ['Prune roses'],
        'suggested_tags' => ['garden'],
        'content_type' => 'article',
        'estimated_minutes' => 2,
    ]]);
    $this->actingAs(User::factory()->create());
    $show = ArticlePage::capture('https://garden.example/winter', 'Winter garden', ArticlePage::readableParagraphs('Roses want pruning in late winter.'));
    $bookmarkId = basename($show);

    // The Member's tag request loads the Bookmark while it is still Pending;
    // the whole of Processing finishes before the tag is saved.
    $arm = changeRightAfterTheNextBookmarkLoad(function (): void {
        test()->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();
    });
    $arm();
    $this->post(route('bookmarks.tags.store', $bookmarkId), ['tag' => 'mine'])->assertRedirect();

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.title', 'Winter garden')
        ->where('bookmark.tags', ['garden', 'mine'])
    );
});
