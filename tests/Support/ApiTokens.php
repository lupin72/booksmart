<?php

namespace Tests\Support;

use App\Models\User;
use Tests\TestCase;

/**
 * API Tokens for tests, created the way a Member creates them: through the
 * API Tokens settings page, in the Member's current Workspace.
 *
 * One test runs many requests in the same application, so the auth guards
 * (and the default guard the API middleware switches to) would carry a user
 * from one request into the next. `client()` starts each API call the way a
 * fresh request does: no user known, only the Bearer token.
 */
final class ApiTokens
{
    /**
     * @param  list<string>  $abilities
     */
    public static function for(User $member, array $abilities, string $name = 'Test client'): string
    {
        self::forgetUsers();

        test()->actingAs($member)
            ->post(route('api-tokens.store'), ['name' => $name, 'abilities' => $abilities])
            ->assertSessionHasNoErrors();

        $token = session('apiToken');

        assert(is_string($token));

        self::forgetUsers();

        return $token;
    }

    /**
     * The test, ready to send one API request with the token.
     */
    public static function client(string $token): TestCase
    {
        self::forgetUsers();

        /** @var TestCase $test */
        $test = test();

        return $test->withToken($token);
    }

    public static function forgetUsers(): void
    {
        config(['auth.defaults.guard' => 'web']);
        app('auth')->forgetGuards();
    }
}
