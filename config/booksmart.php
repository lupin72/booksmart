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
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Reverse proxies (e.g. one terminating HTTPS in front of a self-hosted
    | instance) whose X-Forwarded-* headers are trusted: "*" or a
    | comma-separated list of addresses. Empty trusts none.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES'),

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
    | API
    |--------------------------------------------------------------------------
    |
    | The "connect extension" flow hands a Capture-only API Token to a browser
    | extension by redirecting the Member's browser to the extension's own
    | https address. Only hosts matching "connect_redirect_hosts" (Chrome's
    | chromiumapp.org and Firefox's extensions.allizom.org identity hosts by
    | default; "*" matches any subdomain label) ever receive a token.
    |
    */

    'api' => [
        'connect_redirect_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'BOOKSMART_CONNECT_REDIRECT_HOSTS',
            '*.chromiumapp.org,*.extensions.allizom.org',
        ))))),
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
    | A Workspace has at most "concurrency_per_workspace" Bookmarks in active
    | Processing (Extracting or Enriching) at once; the others stay Pending
    | and start, longest waiting first, as slots free up, so one Workspace's
    | backlog never holds up another Workspace's Processing. Retry waits in
    | the same line.
    |
    */

    'processing' => [
        'tries' => (int) env('BOOKSMART_PROCESSING_TRIES', 3),
        'backoff' => [10, 60],
        'concurrency_per_workspace' => (int) env('BOOKSMART_PROCESSING_CONCURRENCY_PER_WORKSPACE', 3),
        // A Bookmark still in a step this long after its last change (e.g. its
        // worker died) is Failed by booksmart:fail-stale-processing, freeing
        // its slot. Longer than the longest recording takes to transcribe.
        'stale_after_minutes' => (int) env('BOOKSMART_PROCESSING_STALE_AFTER_MINUTES', 360),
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
    | Video and audio (ADR-0012)
    |--------------------------------------------------------------------------
    |
    | URLs on these hosts (or their subdomains), and direct links to audio or
    | video files, are downloaded with yt-dlp, split with ffmpeg into chunks
    | of "chunk_seconds" and transcribed in parallel. Recordings longer than
    | "max_duration_seconds" are refused before anything is downloaded.
    | Audio is kept under "path" only until the Transcript exists, so every
    | queue worker that transcribes must see the same directory. Downloads
    | and transcriptions run on their own "queue", served by Horizon's media
    | supervisor with long timeouts (config/horizon.php, config/queue.php).
    |
    */

    'media' => [
        'max_duration_seconds' => (int) env('BOOKSMART_MEDIA_MAX_DURATION_SECONDS', 3 * 3600),
        'chunk_seconds' => (int) env('BOOKSMART_MEDIA_CHUNK_SECONDS', 600),
        'max_download_bytes' => (int) env('BOOKSMART_MEDIA_MAX_DOWNLOAD_BYTES', 1024 * 1024 * 1024),
        'download_timeout' => (int) env('BOOKSMART_MEDIA_DOWNLOAD_TIMEOUT', 1800),
        'path' => env('BOOKSMART_MEDIA_PATH', storage_path('app/private/media')),
        'queue' => env('BOOKSMART_MEDIA_QUEUE', 'media'),
        'yt_dlp' => env('BOOKSMART_YT_DLP_BINARY', 'yt-dlp'),
        'ffmpeg' => env('BOOKSMART_FFMPEG_BINARY', 'ffmpeg'),
        // JavaScript runtime yt-dlp uses for YouTube; null leaves yt-dlp's default.
        'js_runtime' => env('BOOKSMART_YT_DLP_JS_RUNTIME', 'node'),
        'hosts' => [
            'youtube.com', 'youtu.be', 'youtube-nocookie.com',
            'vimeo.com', 'dailymotion.com', 'dai.ly', 'twitch.tv', 'ted.com',
            'soundcloud.com', 'mixcloud.com', 'bandcamp.com', 'podcasts.apple.com',
        ],
        'file_extensions' => ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'wav', 'flac', 'mp4', 'm4v', 'mov', 'webm', 'mkv'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Transcription
    |--------------------------------------------------------------------------
    |
    | The Transcriber used for audio chunks: a provider of config/ai.php that
    | supports transcription (Groq or OpenAI; null uses its
    | "default_for_transcription") and an optional model.
    |
    */

    'transcription' => [
        'provider' => env('BOOKSMART_TRANSCRIPTION_PROVIDER'),
        'model' => env('BOOKSMART_TRANSCRIPTION_MODEL'),
        'timeout' => (int) env('BOOKSMART_TRANSCRIPTION_TIMEOUT', 300),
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
    | chosen one. Content longer than "max_content_characters" (what fits one
    | model call) is summarised in parts, and the Digest is written from the
    | summaries of the parts. A Template has at most "max_custom_fields"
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

    /*
    |--------------------------------------------------------------------------
    | PDF Bookmarks
    |--------------------------------------------------------------------------
    |
    | A PDF's text is extracted with poppler's pdftotext (and its metadata
    | with pdfinfo); the original file is kept on "disk" (a disk of
    | config/filesystems.php, local or S3) for the Workspace's Members to
    | download. PDFs over "max_bytes" are refused before they are downloaded
    | when the server announces their size, otherwise as soon as the limit
    | is passed. A PDF served from an address without a .pdf extension is
    | only recognised once fetched, within the "fetch.max_bytes" limit.
    |
    */

    'pdf' => [
        'max_bytes' => (int) env('BOOKSMART_PDF_MAX_BYTES', 50 * 1024 * 1024),
        'disk' => env('BOOKSMART_FILES_DISK', env('FILESYSTEM_DISK', 'local')),
        'timeout' => (int) env('BOOKSMART_PDF_TIMEOUT', 120),
        'max_pages' => (int) env('BOOKSMART_PDF_MAX_PAGES', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Workspace exports
    |--------------------------------------------------------------------------
    |
    | An Owner's export of the whole Workspace (Bookmarks, Digests, tags,
    | Content and stored originals) is built in the background as a zip
    | archive on "disk". The emailed download link works for
    | "link_ttl_minutes"; `booksmart:prune-exports` (scheduled hourly)
    | deletes the archives whose link has expired.
    |
    */

    'exports' => [
        'disk' => env('BOOKSMART_EXPORTS_DISK', env('BOOKSMART_FILES_DISK', env('FILESYSTEM_DISK', 'local'))),
        'link_ttl_minutes' => (int) env('BOOKSMART_EXPORT_LINK_TTL_MINUTES', 24 * 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Search (ADR-0004, ADR-0008)
    |--------------------------------------------------------------------------
    |
    | Content is split into Chunks of about "chunk_tokens" tokens. Each Chunk,
    | and each Bookmark's summary, is embedded with the installation's one
    | embedding model: the provider is config/ai.php's
    | "default_for_embeddings" (e.g. "ollama", or an "openai-compatible" one)
    | and the model that provider's "models.embeddings.default". Vectors
    | have "dimensions" values; the vector columns are created with it, so
    | changing it needs a new migration, while changing only the model needs
    | `booksmart:reembed`. When the provider is an OpenAI one, a Workspace's
    | own OpenAI Provider Credentials pay for its embeddings; on the SaaS
    | they are required unless the provider is a local Ollama.
    |
    */

    'search' => [
        'embeddings' => [
            'dimensions' => (int) env('BOOKSMART_EMBEDDINGS_DIMENSIONS', 768),
            'batch_size' => (int) env('BOOKSMART_EMBEDDINGS_BATCH_SIZE', 64),
            'timeout' => (int) env('BOOKSMART_EMBEDDINGS_TIMEOUT', 120),
        ],
        'chunk_tokens' => (int) env('BOOKSMART_SEARCH_CHUNK_TOKENS', 500),
        'results' => (int) env('BOOKSMART_SEARCH_RESULTS', 20),
        // Cosine similarity (0..1) a Chunk or summary needs to the query to count
        // as a match by meaning; below it only shared words can match. Tune it
        // to the embedding model (unrelated texts usually score under 0.3).
        'min_similarity' => (float) env('BOOKSMART_SEARCH_MIN_SIMILARITY', 0.3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Guardrails
    |--------------------------------------------------------------------------
    |
    | The output Guardrails Flag a Digest far longer than asked for (ADR-0009).
    |
    */

    'guardrails' => [
        'max_summary_characters' => (int) env('BOOKSMART_GUARDRAILS_MAX_SUMMARY_CHARACTERS', 1500),
        'max_key_points' => (int) env('BOOKSMART_GUARDRAILS_MAX_KEY_POINTS', 15),
        'max_key_point_characters' => (int) env('BOOKSMART_GUARDRAILS_MAX_KEY_POINT_CHARACTERS', 400),
    ],

    /*
    |--------------------------------------------------------------------------
    | Plugins
    |--------------------------------------------------------------------------
    |
    | Plugins are Composer packages discovered by Laravel (ADR-0006); Owners
    | enable them per Workspace. Members Import files through the Sources of
    | enabled Plugins, up to "imports.max_kilobytes" per file. On the SaaS edition only the Plugins whose
    | ids are listed in "saas_allowed" (comma-separated) can be enabled;
    | self-hosted installations offer every installed Plugin.
    |
    */

    'imports' => [
        // Largest file a Member may upload to Import, in kilobytes.
        'max_kilobytes' => (int) env('BOOKSMART_IMPORT_MAX_KILOBYTES', 50 * 1024),
        // Imports run in the background, one batch of entries per job, on their
        // own queue (served after the Processing steps, see config/horizon.php).
        'queue' => env('BOOKSMART_IMPORTS_QUEUE', 'imports'),
        'batch_size' => (int) env('BOOKSMART_IMPORT_BATCH_SIZE', 50),
        'batch_seconds' => (int) env('BOOKSMART_IMPORT_BATCH_SECONDS', 60),
        // Local disk keeping uploaded files until their Import ends.
        'disk' => env('BOOKSMART_IMPORTS_DISK', 'local'),
    ],

    'plugins' => [
        // First-party Plugins every Workspace starts with (an Owner may disable
        // them); every other Plugin stays off until an Owner enables it.
        'enabled_by_default' => array_values(array_filter(array_map('trim', explode(',', (string) env('BOOKSMART_PLUGINS_ENABLED_BY_DEFAULT', 'import,social'))))),
        'saas_allowed' => array_values(array_filter(array_map('trim', explode(',', (string) env('BOOKSMART_SAAS_PLUGINS', ''))))),
    ],

];
