<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function signUp(string $email): void
{
    test()->post(route('register.store'), [
        'name' => 'Someone',
        'email' => $email,
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);
    auth()->logout();
}

describe('self-hosted', function () {
    beforeEach(fn () => config(['booksmart.edition' => 'self-hosted']));

    test('the first user to sign up becomes the Instance Admin', function () {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', true));

        signUp('first@example.com');

        $this->actingAs(User::query()->where('email', 'first@example.com')->sole())
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.is_instance_admin', true));
    });

    test('registration is closed for everyone after the first user', function () {
        signUp('first@example.com');

        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', false));
        $this->get(route('register'))->assertNotFound();
        $this->post(route('register.store'), [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
        expect(User::query()->where('email', 'intruder@example.com')->exists())->toBeFalse();
    });
});

describe('SaaS', function () {
    beforeEach(fn () => config(['booksmart.edition' => 'saas']));

    test('registration stays open and nobody becomes Instance Admin', function () {
        signUp('first@example.com');

        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', true));
        $this->get(route('register'))->assertOk();

        signUp('second@example.com');

        $this->actingAs(User::query()->where('email', 'second@example.com')->sole())
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_instance_admin', false)
                ->where('currentWorkspace.role', 'owner')
            );

        expect(User::query()->where('email', 'first@example.com')->sole()->is_instance_admin)->toBeFalse();
    });
});
