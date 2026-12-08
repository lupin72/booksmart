<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Prompts\AgentPrompt;
use Tests\Support\WorkspaceFixture;

const TEMPLATE_URL = 'https://fieldnotes.example/2026/03/slow-web';

function templatePage(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/articles/slow-web.html'));
}

/**
 * @param  array<string, mixed>  $customFields
 * @param  list<string>  $tags
 * @return array<string, mixed>
 */
function templateDigest(string $summary = 'Lighter pages respect the reader.', array $customFields = [], array $tags = ['web performance', 'web design']): array
{
    return [
        'summary' => $summary,
        'key_points' => ['Page weight is a choice'],
        'suggested_tags' => $tags,
        'content_type' => 'article',
        'estimated_minutes' => 4,
        ...($customFields === [] ? [] : ['custom_fields' => $customFields]),
    ];
}

test('a new Workspace has a default Template, at version 1, for every Content Type', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/templates')
        ->has('templates', 4)
        ->where('templates.0.contentType', 'article')
        ->where('templates.1.contentType', 'video')
        ->where('templates.2.contentType', 'pdf')
        ->where('templates.3.contentType', 'post')
        ->where('templates.0.version', 1)
        ->where('templates.3.version', 1)
        ->where('templates.0.customFields', [])
        ->where('templates.0.instructions', fn (string $instructions) => str_contains($instructions, 'deciding whether to read the article'))
        ->where('templates.3.instructions', fn (string $instructions) => str_contains($instructions, 'deciding whether the post matters'))
        ->where('workspaceLanguage', 'en')
    );
});

test('an Owner edits a Template and every save creates a new version', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('templates.update', 'article'), [
        'instructions' => 'Write for a busy engineer. One sentence summary.',
        'customFields' => [
            ['name' => 'Action items', 'type' => 'list', 'description' => 'What the reader should do next.'],
        ],
    ])->assertRedirect(route('templates.index'));

    $this->put(route('templates.update', 'article'), [
        'instructions' => 'Write for a busy engineer. Two sentence summary.',
        'customFields' => [
            ['name' => 'Action items', 'type' => 'list', 'description' => ''],
            ['name' => 'Verdict', 'type' => 'text', 'description' => 'Worth reading or not.'],
        ],
    ])->assertRedirect(route('templates.index'));

    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page
        ->where('templates.0.contentType', 'article')
        ->where('templates.0.version', 3)
        ->where('templates.0.instructions', 'Write for a busy engineer. Two sentence summary.')
        ->where('templates.0.customFields', [
            ['name' => 'Action items', 'type' => 'list', 'description' => ''],
            ['name' => 'Verdict', 'type' => 'text', 'description' => 'Worth reading or not.'],
        ])
        ->where('templates.1.version', 1)
    );
});

test('a Template keeps its rules: instructions, at most N Custom Fields, distinct names', function (array $change, string $error) {
    config(['booksmart.enrichment.max_custom_fields' => 2]);
    $this->actingAs(User::factory()->create());

    $this->from(route('templates.index'))
        ->put(route('templates.update', 'video'), $change)
        ->assertRedirect(route('templates.index'))
        ->assertSessionHasErrors($error);

    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('templates.1.version', 1));
})->with([
    'blank instructions' => [['instructions' => '  ', 'customFields' => []], 'instructions'],
    'too many Custom Fields' => [['instructions' => 'Short.', 'customFields' => [
        ['name' => 'One', 'type' => 'text'], ['name' => 'Two', 'type' => 'text'], ['name' => 'Three', 'type' => 'text'],
    ]], 'customFields'],
    'two fields with one name' => [['instructions' => 'Short.', 'customFields' => [
        ['name' => 'Verdict', 'type' => 'text'], ['name' => 'verdict', 'type' => 'list'],
    ]], 'customFields'],
    'an unknown field type' => [['instructions' => 'Short.', 'customFields' => [['name' => 'Verdict', 'type' => 'number']]], 'customFields.0.type'],
]);

test('the Workspace Language an Owner chooses is the language of every new Digest', function () {
    Http::fake([TEMPLATE_URL => fn () => Http::response(templatePage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([templateDigest()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());

    $this->put(route('workspace-language.update'), ['language' => 'de'])->assertRedirect(route('templates.index'));
    $show = $this->post(route('bookmarks.store'), ['url' => TEMPLATE_URL])->headers->get('Location');

    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('workspaceLanguage', 'de'));
    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page->where('digest.language', 'de'));
    DigestAgent::assertPrompted(fn (AgentPrompt $prompt) => str_contains((string) $prompt->agent->instructions(), 'German (de)'));
});

test('Custom Fields of the Template appear in the Digest next to the fixed fields', function () {
    Http::fake([TEMPLATE_URL => fn () => Http::response(templatePage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([templateDigest(customFields: [
        'action_items' => ['Set a page weight budget', '  ', 'Drop the autoplay video'],
        'verdict' => 'Worth reading.',
    ])])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $this->put(route('templates.update', 'article'), [
        'instructions' => 'Write for a busy engineer.',
        'customFields' => [
            ['name' => 'Action items', 'type' => 'list', 'description' => 'What the reader should do next.'],
            ['name' => 'Verdict', 'type' => 'text', 'description' => ''],
        ],
    ]);

    $show = $this->post(route('bookmarks.store'), ['url' => TEMPLATE_URL])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('digest.summary', 'Lighter pages respect the reader.')
        ->where('digest.keyPoints', ['Page weight is a choice'])
        ->where('digest.estimatedMinutes', 4)
        ->where('digest.templateVersion', 2)
        ->where('digest.customFields', [
            ['name' => 'Action items', 'type' => 'list', 'value' => ['Set a page weight budget', 'Drop the autoplay video']],
            ['name' => 'Verdict', 'type' => 'text', 'value' => 'Worth reading.'],
        ])
    );
    DigestAgent::assertPrompted(function (AgentPrompt $prompt) {
        $instructions = (string) $prompt->agent->instructions();

        return str_contains($instructions, 'Write for a busy engineer.')
            && str_contains($instructions, 'Action items')
            && str_contains($instructions, 'What the reader should do next.')
            && str_contains($instructions, 'Verdict');
    });
});

test('a Digest whose model output lacks a Custom Field still keeps every fixed field', function () {
    Http::fake([TEMPLATE_URL => fn () => Http::response(templatePage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([templateDigest()])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $this->put(route('templates.update', 'article'), [
        'instructions' => 'Write for a busy engineer.',
        'customFields' => [['name' => 'Verdict', 'type' => 'text', 'description' => '']],
    ]);

    $show = $this->post(route('bookmarks.store'), ['url' => TEMPLATE_URL])->headers->get('Location');

    $this->get((string) $show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('digest.summary', 'Lighter pages respect the reader.')
        ->where('digest.customFields', [['name' => 'Verdict', 'type' => 'text', 'value' => '']])
    );
});

test('editing a Template never Reprocesses; the detail page shows the Digest is from an older version until the Bookmark is Reprocessed', function () {
    Http::fake([TEMPLATE_URL => fn () => Http::response(templatePage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([templateDigest('First Digest.'), templateDigest('Digest with the new Template.')])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $show = (string) $this->post(route('bookmarks.store'), ['url' => TEMPLATE_URL])->headers->get('Location');
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('digest.templateVersion', 1)
        ->where('digest.outOfDate', false)
    );

    $this->put(route('templates.update', 'article'), ['instructions' => 'Write for a busy engineer.', 'customFields' => []]);

    DigestAgent::assertPromptedTimes(1);
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('digest.summary', 'First Digest.')
        ->where('digest.templateVersion', 1)
        ->where('digest.currentTemplateVersion', 2)
        ->where('digest.outOfDate', true)
    );

    $this->post(route('bookmarks.reprocess', basename($show)))->assertRedirect($show);

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('digest.summary', 'Digest with the new Template.')
        ->where('digest.templateVersion', 2)
        ->where('digest.outOfDate', false)
    );
});

test('an Owner Reprocesses every out-of-date Bookmark with the new Template, keeping User Tags', function () {
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(templatePage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([
        templateDigest('Old one.', tags: ['web design']),
        templateDigest('Old two.', tags: ['web design']),
        templateDigest('Up to date.', tags: ['web design']),
        templateDigest('New Digest.', tags: ['minimalism']),
        templateDigest('New Digest.', tags: ['minimalism']),
    ])->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
    $one = (string) $this->post(route('bookmarks.store'), ['url' => 'https://fieldnotes.example/one'])->headers->get('Location');
    $two = (string) $this->post(route('bookmarks.store'), ['url' => 'https://fieldnotes.example/two'])->headers->get('Location');
    $this->post(route('bookmarks.tags.store', basename($one)), ['tag' => 'Slow Web']);
    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('outOfDateBookmarks', 0));

    $this->put(route('templates.update', 'article'), ['instructions' => 'Write for a busy engineer.', 'customFields' => []]);
    $current = (string) $this->post(route('bookmarks.store'), ['url' => 'https://fieldnotes.example/three'])->headers->get('Location');
    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('outOfDateBookmarks', 2));

    $this->post(route('templates.reprocess'))->assertRedirect(route('templates.index'));

    DigestAgent::assertPromptedTimes(5);
    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('outOfDateBookmarks', 0));
    $this->get($one)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('digest.summary', 'New Digest.')
        ->where('digest.templateVersion', 2)
        ->where('bookmark.userTags', ['slow web'])
        ->where('bookmark.tags', ['minimalism', 'slow web'])
    );
    $this->get($two)->assertInertia(fn (Assert $page) => $page->where('digest.summary', 'New Digest.'));
    $this->get($current)->assertInertia(fn (Assert $page) => $page->where('digest.summary', 'Up to date.'));
});

test("Reprocessing out-of-date Bookmarks leaves another Workspace's Bookmarks alone", function () {
    Http::fake(['https://fieldnotes.example/*' => fn () => Http::response(templatePage(), 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([templateDigest('Theirs.'), templateDigest('Mine.'), templateDigest('Mine, again.')])->preventStrayPrompts();
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner);
    $theirs = (string) $this->post(route('bookmarks.store'), ['url' => 'https://fieldnotes.example/theirs'])->headers->get('Location');
    $this->put(route('templates.update', 'article'), ['instructions' => 'Mallory wording.', 'customFields' => []]);
    $other->remember(basename($theirs), 'https://fieldnotes.example/theirs', 'Mallory wording.');

    $this->actingAs(User::factory()->create());
    $this->post(route('bookmarks.store'), ['url' => 'https://fieldnotes.example/mine']);
    $this->put(route('templates.update', 'article'), ['instructions' => 'My wording.', 'customFields' => []]);

    expect($this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('outOfDateBookmarks', 1)))
        ->toHideWorkspace($other);
    $this->post(route('templates.reprocess'));

    DigestAgent::assertPromptedTimes(3);
    $this->actingAs($other->owner)->get($theirs)->assertInertia(fn (Assert $page) => $page
        ->where('digest.summary', 'Theirs.')
        ->where('digest.outOfDate', true)
    );
});

test('the Workspace Language must be one Booksmart offers', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('workspace-language.update'), ['language' => 'klingon'])->assertSessionHasErrors('language');

    $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('workspaceLanguage', 'en'));
});

test('there is no Template for an unknown Content Type', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('templates.update', 'podcast'), ['instructions' => 'Short.', 'customFields' => []])->assertNotFound();
});
