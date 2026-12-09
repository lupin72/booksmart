<?php

namespace Booksmart\Plugins\Fixture;

use Booksmart\Contracts\Plugins\Plugin;
use Illuminate\Support\ServiceProvider;

/**
 * Discovered by Laravel from composer.json; all a Plugin needs to do is tag
 * its Plugin descriptor.
 */
class FixtureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([FixturePlugin::class], Plugin::class);
    }
}
