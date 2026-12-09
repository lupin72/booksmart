<?php

use App\Bookmarking\BookmarkingServiceProvider;
use App\Enrichment\EnrichmentServiceProvider;
use App\Identity\IdentityServiceProvider;
use App\Identity\PluginsServiceProvider;
use App\Ingestion\IngestionServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Search\SearchServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
    IdentityServiceProvider::class,
    PluginsServiceProvider::class,
    BookmarkingServiceProvider::class,
    IngestionServiceProvider::class,
    EnrichmentServiceProvider::class,
    SearchServiceProvider::class,
];
