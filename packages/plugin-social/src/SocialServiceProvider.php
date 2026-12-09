<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\Plugins\Plugin;
use Illuminate\Support\ServiceProvider;

/**
 * Discovered by Laravel from composer.json.
 */
class SocialServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([SocialPlugin::class], Plugin::class);
    }
}
