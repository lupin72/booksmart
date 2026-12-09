<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Tests\Support\ArticlePage;
use Tests\Support\WorkspaceFixture;

test('a Member switches between their Workspaces and never sees anyone else\'s Bookmarks, in the list or in Search', function () {
    DigestAgent::fake(fn () => [
        'summary' => 'Notes about a garden.',
        'key_points' => ['Plants'],
        'suggested_tags' => ['garden'],
        'content_type' => 'article',
        'estimated_minutes' => 2,
    ]);

    $ada = User::factory()->create(['name' => 'Ada']);
    $grace = WorkspaceFixture::create('Grace')->addMember($ada);
    $mallory = WorkspaceFixture::create('Mallory');

    $this->actingAs($grace->owner);
    ArticlePage::capture('https://grace.example/roses', 'Grace pruning roses', ArticlePage::readableParagraphs('Roses in the garden want pruning in late winter.'));
    $this->actingAs($mallory->owner);
    ArticlePage::capture('https://mallory.example/tulips', 'Mallory planting tulips', ArticlePage::readableParagraphs('Tulips in the garden want planting in autumn.'));

    $this->actingAs($ada);

    $page = visit('/bookmarks');

    $page->assertSeeIn('@workspace-switcher', "Ada's Workspace")
        ->assertDontSee('Grace pruning roses')
        ->assertDontSee('Mallory planting tulips')
        ->click('@workspace-switcher')
        ->assertSee("Grace's Workspace")
        ->assertDontSee("Mallory's Workspace")
        ->click("Grace's Workspace")
        ->assertSeeIn('@workspace-switcher', "Grace's Workspace")
        ->navigate('/bookmarks')
        ->assertSee('Grace pruning roses')
        ->assertDontSee('Mallory planting tulips')
        ->navigate('/search')
        ->fill('q', 'garden')
        ->press('@search-button')
        ->assertSee('Grace pruning roses')
        ->assertDontSee('Mallory planting tulips')
        ->assertNoJavaScriptErrors();
});
