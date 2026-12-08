<?php

use App\Identity\Infrastructure\InvitationNotification;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

test('an Owner invites someone who creates an account from the link and joins as a Member', function () {
    Notification::fake();
    $grace = User::factory()->create(['name' => 'Grace']);

    $this->actingAs($grace);

    visit('/settings/profile')
        ->click('Members')
        ->assertPathIs('/settings/members')
        ->fill('email', 'ada@example.com')
        ->press('@send-invitation-button')
        ->assertSeeIn('@pending-invitations', 'ada@example.com')
        ->assertNoJavaScriptErrors();

    $link = null;
    Notification::assertSentTo(new AnonymousNotifiable, InvitationNotification::class, function (InvitationNotification $notification) use (&$link) {
        $link = $notification->link;

        return true;
    });

    auth()->guard('web')->logout();

    visit((string) $link)
        ->assertSeeIn('@invitation-summary', "Grace's Workspace")
        ->fill('name', 'Ada')
        ->fill('password', 'password')
        ->fill('password_confirmation', 'password')
        ->press('@accept-invitation-button')
        ->assertPathIs('/dashboard')
        ->assertSeeIn('@workspace-switcher', "Grace's Workspace")
        ->navigate('/settings/profile')
        ->assertDontSee('Members')
        ->assertNoJavaScriptErrors();
});
