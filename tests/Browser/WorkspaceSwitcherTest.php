<?php

use App\Models\User;
use Tests\Support\WorkspaceFixture;

test('a Member switches between their Workspaces from the sidebar and never sees anyone else\'s', function () {
    $ada = User::factory()->create(['name' => 'Ada']);
    WorkspaceFixture::create('Grace')->addMember($ada);
    WorkspaceFixture::create('Mallory');

    $this->actingAs($ada);

    $page = visit('/dashboard');

    $page->assertSeeIn('@workspace-switcher', "Ada's Workspace")
        ->click('@workspace-switcher')
        ->assertSee("Grace's Workspace")
        ->assertDontSee("Mallory's Workspace")
        ->click("Grace's Workspace")
        ->assertSeeIn('@workspace-switcher', "Grace's Workspace")
        ->assertNoJavaScriptErrors();
});
