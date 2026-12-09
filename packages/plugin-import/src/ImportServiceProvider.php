<?php

namespace Booksmart\Plugins\Import;

use Booksmart\Contracts\Plugins\Plugin;
use Illuminate\Support\ServiceProvider;

/**
 * Discovered by Laravel from composer.json.
 */
class ImportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ImportPlugin::class], Plugin::class);
    }
}
