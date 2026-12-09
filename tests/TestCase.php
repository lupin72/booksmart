<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Embeddings;
use Laravel\Fortify\Features;
use Tests\Support\FakeDns;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Outside boundaries (ADR-0011): no real DNS lookups or HTTP requests.
        FakeDns::install();
        Http::preventStrayRequests();

        // Every Bookmark is indexed for Search before it is Ready: embeddings
        // come from a (faked) local Ollama, as random vectors unless a test
        // fakes them its own way.
        config(['ai.default_for_embeddings' => 'ollama']);
        Embeddings::fake();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
