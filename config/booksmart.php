<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Edition
    |--------------------------------------------------------------------------
    |
    | "self-hosted": the first user to sign up becomes the Instance Admin and
    | public registration closes afterwards (further users join by invitation).
    | "saas": registration stays open; every sign-up gets a personal Workspace.
    |
    */

    'edition' => env('BOOKSMART_EDITION', 'self-hosted'),

    /*
    |--------------------------------------------------------------------------
    | Invitations
    |--------------------------------------------------------------------------
    |
    | How long an invitation link stays valid. Each link works once.
    |
    */

    'invitations' => [
        'expire_after_days' => (int) env('BOOKSMART_INVITATION_EXPIRE_DAYS', 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Processing
    |--------------------------------------------------------------------------
    |
    | Each Processing step is a queued job. A step that throws unexpectedly is
    | retried "tries" times in all, waiting "backoff" seconds between tries,
    | then the Bookmark is Failed at that step.
    |
    */

    'processing' => [
        'tries' => (int) env('BOOKSMART_PROCESSING_TRIES', 3),
        'backoff' => [10, 60],
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound fetching (guarded HTTP client)
    |--------------------------------------------------------------------------
    |
    | Every URL a user gives Booksmart is fetched through one client that
    | refuses private, loopback, link-local and cloud-metadata addresses
    | (after DNS resolution and on every redirect) and caps redirects,
    | response size and time.
    |
    */

    'fetch' => [
        'max_bytes' => (int) env('BOOKSMART_FETCH_MAX_BYTES', 10 * 1024 * 1024),
        'timeout' => (int) env('BOOKSMART_FETCH_TIMEOUT', 20),
        'connect_timeout' => (int) env('BOOKSMART_FETCH_CONNECT_TIMEOUT', 5),
        'max_redirects' => (int) env('BOOKSMART_FETCH_MAX_REDIRECTS', 5),
        'user_agent' => env('BOOKSMART_FETCH_USER_AGENT', 'Booksmart/1.0 (+https://github.com/lupin72/booksmart)'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Enrichment
    |--------------------------------------------------------------------------
    |
    | "provider" and "model" name a provider of config/ai.php (null uses its
    | default). A self-hosted installation can set "provider" to
    | "claude-code" to use the Instance Admin's Claude subscription, and
    | "fallback_provider" (e.g. "anthropic") to keep going when that provider
    | is rate limited. A Workspace's own Provider Credentials always take
    | precedence; on the SaaS they are the only credentials used (ADR-0003)
    | and "claude-code" is refused at boot. "language" is the Workspace Language of a Workspace whose Owner has not
    | chosen one. Content longer than "max_content_characters" is cut before
    | it is sent to the model. A Template has at most "max_custom_fields"
    | Custom Fields.
    |
    */

    'enrichment' => [
        'provider' => env('BOOKSMART_ENRICHMENT_PROVIDER'),
        'model' => env('BOOKSMART_ENRICHMENT_MODEL'),
        'fallback_provider' => env('BOOKSMART_ENRICHMENT_FALLBACK_PROVIDER'),
        'fallback_model' => env('BOOKSMART_ENRICHMENT_FALLBACK_MODEL'),
        'language' => env('BOOKSMART_WORKSPACE_LANGUAGE', 'en'),
        'max_content_characters' => (int) env('BOOKSMART_ENRICHMENT_MAX_CONTENT_CHARACTERS', 120_000),
        'max_custom_fields' => (int) env('BOOKSMART_MAX_CUSTOM_FIELDS', 5),
    ],

];
