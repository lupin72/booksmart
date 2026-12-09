<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

test('a visitor can sign up, verify their email and reach the dashboard', function () {
    Notification::fake();

    $page = visit('/register');

    $page->assertSee('Create an account')
        ->fill('name', 'Ada Lovelace')
        ->fill('email', 'ada@example.com')
        ->fill('password', 'correct-horse-battery')
        ->fill('password_confirmation', 'correct-horse-battery')
        ->click('@register-user-button')
        ->assertPathIs('/email/verify');

    $user = User::query()->where('email', 'ada@example.com')->sole();

    $verificationUrl = '';
    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$verificationUrl): bool {
        $verificationUrl = $notification->toMail($user)->actionUrl;

        return true;
    });

    $page->navigate($verificationUrl)
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});
