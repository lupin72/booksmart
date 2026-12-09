<?php

use App\Models\User;
use Tests\Support\ApiTokens;

test('API errors share one JSON shape, whatever the client accepts', function (?string $token, string $method, string $path, int $status, array $error) {
    $client = match ($token) {
        null => $this,
        'valid' => ApiTokens::client(ApiTokens::for(User::factory()->create(), ['bookmarks:read'])),
        default => ApiTokens::client($token),
    };

    $client->call($method, $path, server: ['HTTP_ACCEPT' => 'text/html'])
        ->assertStatus($status)
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['error' => $error]);
})->with([
    'no token' => [null, 'GET', '/api/v1/bookmarks', 401, ['code' => 'unauthenticated', 'message' => 'Send a valid API Token as a Bearer token.']],
    'unknown token' => ['999|not-a-real-token', 'GET', '/api/v1/bookmarks', 401, ['code' => 'unauthenticated', 'message' => 'Send a valid API Token as a Bearer token.']],
    'unknown endpoint' => ['valid', 'GET', '/api/v1/nothing-here', 404, ['code' => 'not_found', 'message' => 'Not found.']],
    'wrong method' => ['valid', 'PUT', '/api/v1/bookmarks', 405, ['code' => 'method_not_allowed', 'message' => 'This method is not allowed here.']],
]);
