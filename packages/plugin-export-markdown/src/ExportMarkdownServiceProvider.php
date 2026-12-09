<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Booksmart\Contracts\Plugins\Plugin;
use Illuminate\Support\ServiceProvider;

/**
 * Discovered by Laravel from composer.json: tags the Plugin descriptor and
 * adds the Plugin's own table (its copy of the Ready Bookmarks).
 */
class ExportMarkdownServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ExportMarkdownPlugin::class], Plugin::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
