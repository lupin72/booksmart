<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

/**
 * Boots a fresh application with the given environment variables.
 *
 * @param  array<string, string>  $env
 */
function bootWith(array $env): Application
{
    foreach ($env as $name => $value) {
        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    try {
        /** @var Application $app */
        $app = require Application::inferBasePath().'/bootstrap/app.php';
        // Reloading .env would overwrite the variables above, so read none:
        // everything else is already in the environment of this test run.
        $app->loadEnvironmentFrom('.env.none');
        $app->make(Kernel::class)->bootstrap();

        return $app;
    } finally {
        foreach (array_keys($env) as $name) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }
}

test('the SaaS refuses to boot with the claude-code driver', function (array $env) {
    expect(fn () => bootWith(['BOOKSMART_EDITION' => 'saas', ...$env]))
        ->toThrow(RuntimeException::class, 'self-hosted installations only');
})->with([
    'as the Enrichment provider' => [['BOOKSMART_ENRICHMENT_PROVIDER' => 'claude-code']],
    'as the fallback provider' => [['BOOKSMART_ENRICHMENT_FALLBACK_PROVIDER' => 'claude-code']],
    'as the default AI provider' => [['AI_DEFAULT' => 'claude-code']],
    'with a subscription token' => [['CLAUDE_CODE_OAUTH_TOKEN' => 'sk-ant-oat01-subscription']],
]);

test('a self-hosted installation boots with the claude-code driver', function () {
    $app = bootWith([
        'BOOKSMART_EDITION' => 'self-hosted',
        'BOOKSMART_ENRICHMENT_PROVIDER' => 'claude-code',
        'CLAUDE_CODE_OAUTH_TOKEN' => 'sk-ant-oat01-subscription',
    ]);

    expect($app->isBooted())->toBeTrue()
        ->and($app['config']->get('booksmart.enrichment.provider'))->toBe('claude-code');
});

test('the SaaS boots with API providers', function () {
    $app = bootWith(['BOOKSMART_EDITION' => 'saas', 'BOOKSMART_ENRICHMENT_PROVIDER' => 'anthropic']);

    expect($app->isBooted())->toBeTrue()
        ->and($app['config']->get('booksmart.edition'))->toBe('saas');
});
