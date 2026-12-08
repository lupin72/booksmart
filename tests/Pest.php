<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\WorkspaceFixture;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature and browser tests boot the application and run against the real
| PostgreSQL + pgvector database (ADR-0011). Unit tests stay framework-free.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

/*
|--------------------------------------------------------------------------
| Workspace isolation (ADR-0002)
|--------------------------------------------------------------------------
|
| expect($responseOrQueryResult)->toHideWorkspace($otherWorkspace)
|
| Passes when nothing that identifies $otherWorkspace's data (its id, its
| name and every value given to WorkspaceFixture::remember()) appears in the
| value. A TestResponse is checked through its body and, for Inertia pages,
| its decoded props; anything else (DTOs, arrays, collections returned by a
| read query) is checked through its JSON form. Every tenant-owned read path
| gets a test using this expectation.
|
*/

expect()->extend('toHideWorkspace', function (WorkspaceFixture $other) {
    $value = $this->value;

    // Page props are embedded as HTML-escaped JSON, so decode entities and
    // look for both the raw and the JSON-escaped form of every marker.
    $haystack = $value instanceof TestResponse
        ? html_entity_decode((string) $value->getContent(), ENT_QUOTES | ENT_HTML5).' '.$value->headers->get('Location')
        : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    foreach ($other->markers() as $marker) {
        $jsonEscaped = substr(json_encode($marker, JSON_THROW_ON_ERROR), 1, -1);

        expect(str_contains($haystack, $marker) || str_contains($haystack, $jsonEscaped))
            ->toBeFalse("Another Workspace's data leaked: [{$marker}] was exposed.");
    }

    return $this;
});
