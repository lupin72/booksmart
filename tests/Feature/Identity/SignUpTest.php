<?php

use Inertia\Testing\AssertableInertia as Assert;

test('signing up creates a personal Workspace owned by the new user and makes it current', function () {
    $this->post(route('register.store'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWorkspace.name', "Ada Lovelace's Workspace")
            ->where('currentWorkspace.role', 'owner')
            ->has('workspaces', 1)
            ->where('workspaces.0.name', "Ada Lovelace's Workspace")
            ->where('workspaces.0.role', 'owner')
            ->where('workspaces.0.current', true)
        );
});
