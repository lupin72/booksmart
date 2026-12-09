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
        $this->mergeConfigFrom(__DIR__.'/../config/booksmart-social.php', 'booksmart-social');
        $this->app->tag([SocialPlugin::class], Plugin::class);
        $this->app->when(InstagramPostExtractor::class)
            ->needs('$graphVersion')
            ->giveConfig('booksmart-social.meta_graph_version');
    }
}
