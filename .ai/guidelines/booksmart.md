# Booksmart project guidelines

Booksmart saves links (articles, PDFs, videos, social posts), extracts their Content, writes a Digest with AI and indexes them for hybrid Search. Read these before changing code:

- `GLOSSARY.md`: the domain language. Use its terms in class, method, route, table and test names (Bookmark, Capture, Workspace, Member, Processing, Digest, Chunk, ...) and avoid the words it lists under _Avoid_.
- `docs/adr/`: architecture decisions. Read the ADRs that touch the area you work in; do not contradict one without writing a new ADR.

## Development environment

Everything runs in containers through Laravel Sail (PHP 8.4, Node, PostgreSQL + pgvector, Redis). Never run `php`, `composer`, `npm` or `artisan` on the host: use `vendor/bin/sail artisan ...`, `vendor/bin/sail composer ...`, `vendor/bin/sail npm ...`, `vendor/bin/sail test`.

## Bounded contexts (ADR-0005)

The core is split into five bounded contexts. They talk to each other only through domain events; no context reads or writes another context's tables or models.

- **Bookmarking**: Capture, the Bookmark aggregate, Canonical URL uniqueness, tags (User Tag vs Suggested Tag), Notes, favourites, read state, Reprocess.
- **Ingestion**: Extraction of Content (articles, PDFs, Transcripts of audio/video, social posts) through `ContentExtractor` implementations and the guarded HTTP client.
- **Enrichment**: the Digest (summary, key points, Suggested Tags, Content Type, estimated time, Custom Fields) from the Workspace's Template, plus Guardrails and Usage records.
- **Search**: Chunks, embeddings (pgvector) and full-text vectors, merged with reciprocal-rank fusion; always scoped to one Workspace.
- **Identity/Tenancy**: users, Workspaces, Members (Owner or Member), Instance Admin, invitations, Provider Credentials (ADR-0002).

Processing (`Pending → Extracting → Enriching → Indexing → Ready`, or `Failed(step, reason)`) is driven by events: each step is an idempotent queued job triggered by the previous step's domain event, not a fixed job chain.

### Processing steps: where to plug in

- **State machine**: `App\Bookmarking\Domain\Processing` (pure, unit-tested) with `ProcessingStep`, which knows each step's state, the state it starts from and the state it leads to. A new step is a new `ProcessingStep` case plus a `Bookmark::complete...()` method that records its event.
- **Events**: public domain events live in `booksmart/contracts` (`Booksmart\Contracts\Events\*`: `BookmarkCaptured`, `ContentExtracted`, `BookmarkEnriched`, `BookmarkIndexed` (Ready), `BookmarkProcessingFailed`). The Bookmark aggregate records them; `CaptureBookmark` and `ProcessingSteps` dispatch them after saving. React to one with `Event::listen()` in your context's service provider; never edit another context's provider.
- **A step job** extends `App\Bookmarking\Application\ProcessingStepListener` (a queued listener): implement `step()` and `perform($bookmark, $steps)`, end `perform()` with the matching `ProcessingSteps::complete...()`, and throw `ProcessingStepFailed('reason for the Member')` when retrying cannot help. The base class skips work that is not due (idempotency), retries other exceptions (`booksmart.processing.tries`/`backoff`) and then fails the step. Existing steps: `App\Ingestion\Application\ExtractContent` (on `BookmarkCaptured`), `App\Enrichment\Application\EnrichBookmark` (on `ContentExtracted`) and `App\Search\Application\IndexBookmark` (on `BookmarkEnriched`). Work that is not a Processing state (e.g. exports) is a plain listener of `BookmarkIndexed`, which means Ready.
- **Retry and Reprocess**: `Bookmark::retry()` puts a Failed Bookmark back in the state of its failed step; `Bookmark::reprocess()` puts a Ready or Failed one back to Pending. Both record `BookmarkProcessingResumed(step, reprocess)`, so **every step job must also listen to `BookmarkProcessingResumed`** (`Event::listen([ContentExtracted::class, BookmarkProcessingResumed::class], EnrichBookmark::class)`); the base listener ignores it when it names another step. A retried step must not redo earlier steps' work (read their stored results).
- **Concurrency per Workspace**: a Workspace has at most `booksmart.processing.concurrency_per_workspace` (default 3) Bookmarks in active Processing (the state of any `ProcessingStep`). `ProcessingSteps::begin()` starts a Pending Bookmark only through `ProcessingLine::startOrWait()` (a PostgreSQL advisory lock per Workspace); otherwise it stays Pending in `processing_line`. When a Bookmark becomes Ready or Failed, `LetWaitingBookmarksIn` lets the longest-waiting ones in by dispatching the internal `WaitingBookmarkLetIn` event, so **the first step's job must also listen to `WaitingBookmarkLetIn`** (`ExtractContent` does). A new final event that ends Processing (e.g. after an Indexing step) must also be added to `LetWaitingBookmarksIn`'s listeners in `BookmarkingServiceProvider`. Retry resumes a step straight away (it counts against the limit but is not held back).
- **Tags**: `Bookmark::tag()` (add or confirm → User Tag) and `untag()` (remove; remembered in `bookmark_removed_tags` so Enrichment never suggests it again). `completeEnrichment()` drops Suggested Tags that are User Tags or removed tags. `bookmark_tags.kind` is `user` or `suggested`. Member changes to one Bookmark load with `App\Bookmarking\Application\WorkspaceBookmarks::get()` (Workspace-scoped) and save with its `save()` (dispatches the events).
- **Extraction**: implement `Booksmart\Contracts\Ingestion\ContentExtractor` and tag it: `$this->app->tag([PdfExtractor::class], ContentExtractor::class)`. Extractors are asked by descending `priority()`; the generic `ArticleExtractor` has priority 0 and claims everything. Throw `ExtractionFailed('reason')` for a clear failure.
- **Fetching**: always through `Booksmart\Contracts\Http\GuardedHttpClient` (SSRF checks after DNS and on every redirect, size/time/redirect limits from `config('booksmart.fetch')`). A response over the size limit throws `ResponseTooLarge` (a `FetchFailed` carrying `maxBytes`), before the body is read when `Content-Length` announces it. In tests DNS is faked by `Tests\Support\FakeDns` (`FakeDns::point('host', '10.0.0.5')`) and stray HTTP requests are refused.
- **Video and audio** (ADR-0012): `MediaExtractor` (priority 50, hosts and file extensions in `config('booksmart.media')`) reads metadata with `YtDlp`, refuses live streams and over-long recordings, then throws `ExtractionContinuesInBackground` (the Bookmark stays Extracting) and dispatches `TranscribeRecording` (download + `Ffmpeg` split) → a `Bus::batch` of `TranscribeAudioChunk` jobs through the `Booksmart\Contracts\Ingestion\Transcriber` contract (core: `AiTranscriber`). When the batch is done, `TranscriptReady` re-runs `ExtractContent`, which stitches the chunks in order. Chunk Transcripts live in `audio_chunks` until stitched, so a re-run only transcribes the missing ones; audio is deleted on success and failure. Download and chunk jobs run on the `media` queue (`booksmart.media.queue`), served by Horizon's `supervisor-media` on the `redis-media` connection with hour-long timeouts; in tests drain it with `queue:work --queue=default,media`. yt-dlp and ffmpeg are in the Sail image (`docker/8.4/Dockerfile`) and CI. The self-hosting image (`Dockerfile`, `deploy/compose.yaml`, docs/self-hosting.md) has them too, plus the Claude Code CLI and pdftotext. In tests fake them with `Process::fake` closures that write the files (see `tests/Feature/Ingestion/MediaBookmarkTest.php`) and the Transcriber with `Transcription::fake()`.
- **Over-long Content**: `App\Enrichment\Application\PartSummaries` splits Content longer than `booksmart.enrichment.max_content_characters` (`ContentParts`), summarises each part with `PartSummaryAgent`, and the Digest is written from the part summaries. Fake it with `PartSummaryAgent::fake()`.
- **Enrichment**: the prompt is built by `App\Enrichment\Domain\DigestPrompt` (Content only in the message, inside `<content>` delimiters it cannot close; no tools on `DigestAgent`). Templates and the Workspace Language come from `App\Enrichment\Domain\Templates` (`DatabaseTemplates`: every version of each Workspace Template, seeded from `DefaultTemplates` on first use; Owners revise them with `ReviseTemplate`, which never triggers Reprocess). Each Digest stores the Template's Content Type and version (`digests.template_content_type`, `template_version`) and its Custom Fields; `App\Enrichment\Read\OutOfDateDigests` finds the Digests produced by an older version.
- **AI providers (ADR-0003)**: Enrichment prompts through `App\Enrichment\Application\EnrichmentModel`, which picks the provider: the Workspace's Provider Credentials first (Anthropic, else OpenAI); on the SaaS nothing else (the step Fails with a clear reason); self-hosted falls back to `booksmart.enrichment.provider` (e.g. `claude-code`) and, on a rate limit, `booksmart.enrichment.fallback_provider`. A rejected subscription token raises `SubscriptionTokenRejected` (Identity emails the Instance Admin, at most hourly) and Fails the step. `ClaudeSubscriptionPolicy` refuses `claude-code` at boot on the SaaS. For embeddings or transcription with a Workspace's own key, get `App\Identity\Read\ProviderCredentials::providerConfig($workspaceId, AiProvider::OpenAI)` and pass `[Ai::build($config)->name()]` as the provider. In tests, fake the agent and branch on `$provider->driver()` in the fake closure.
- **Usage**: `App\Enrichment\Application\RecordUsage` listens to laravel/ai's `AgentPrompted`, `EmbeddingsGenerated` and `TranscriptionGenerated` and stores one `usage_records` row per successful AI call (provider driver, model, tokens as reported). It attributes the call to `App\Bookmarking\Application\ProcessingScope::current()`: every `ProcessingStepListener` runs inside one, and jobs dispatched from inside inherit it (hidden Context). Work outside a step listener (e.g. `booksmart:reembed`) wraps its AI calls in `ProcessingScope::run($workspaceId, $bookmarkId, 'indexing', fn () => ...)`; calls outside any scope are not recorded. Make AI calls through laravel/ai so they are counted. The Owner-only page is `settings/usage` (`App\Enrichment\Read\UsageTotals`).
- **Search** (ADR-0004, ADR-0008): `IndexBookmark` splits the Content into ~500-token Chunks (`App\Search\Domain\Chunking`, pure), embeds each Chunk and the title + summary through `App\Search\Application\EmbeddingModel` (provider `config('ai.default_for_embeddings')` with its default embeddings model, dimensions from `config('booksmart.search.embeddings.dimensions')`; the Workspace's OpenAI Provider Credentials when the provider is an OpenAI one, required on the SaaS unless it is Ollama) and replaces the rows in `search_documents` and `chunks` (`SearchIndex`); every vector records its model. Full-text vectors are generated columns with the `simple` configuration. `App\Search\Read\SearchBookmarks` (route `search`) ranks by vector similarity (only vectors of the current model) and by full text, fuses them with `RankFusion` (reciprocal ranks, k = 60, pure) and returns each Bookmark with its best Chunk; if the query cannot be embedded it searches by words only. `booksmart:reembed` recomputes the vectors of another model. The vector columns are sized by `dimensions` at migration time. In tests `Embeddings::fake()` is on by default (`Tests\TestCase`); use `Tests\Support\ConceptEmbeddings::fake([...])` to tell meaning from words and `Tests\Support\ArticlePage::capture()` for quick article Bookmarks. Note that laravel/ai keeps recorded embedding prompts across `Embeddings::fake()` calls: record in your own fake closure when a test needs a fresh count.
- **PDFs**: `PdfExtractor` (priority 10) claims `.pdf` addresses; `ArticleExtractor` hands it any other response that is a PDF (`PdfExtractor::isPdf()`). `Poppler` runs `pdfinfo` and `pdftotext` (in the Sail image and CI); `OriginalFiles` keeps the original on `config('booksmart.pdf.disk')` under `workspaces/{workspace}/bookmarks/{bookmark}/` and in `bookmark_originals`, read by `App\Ingestion\Read\Originals` and downloaded from `bookmarks.original` (Workspace-scoped, 404 otherwise). In tests fake the tools with `Process::fake(['*pdfinfo*' => ..., '*pdftotext*' => ...])` and the disk with `Storage::fake('local')` (see `tests/Feature/Ingestion/PdfBookmarkTest.php`).
- **Favourite, read state and Note**: Member-owned fields of the Bookmark aggregate (`markFavourite()`, `markRead()`, `editNote()`; columns `bookmarks.is_favourite`, `is_read`, `note`), kept by Reprocess. Changing the Note records the public `BookmarkNoteEdited` event: listen to it to refresh anything built from the Note (exports); read it with `App\Bookmarking\Read\Notes`. Search keeps the Note in `search_documents.note` (full text, weight B) through `IndexNote` and the Indexing step. The list's filters (`tag`, `type`, `favourite`, `read`, `state` query parameters) are `App\Bookmarking\Read\BookmarkFilters`, applied by `BookmarkList::inWorkspace()`; the Search route takes the same parameters and narrows the fused ranking with `BookmarkList::narrow()` before the result limit.
- **Detail page**: `BookmarkController@show` composes one read model per context (`BookmarkDetails`, `Contents`, `Digests`, `Originals`).
- **Tests**: to observe Pending, set `config(['queue.default' => 'database'])` and run the worker with `$this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])`; recorded pages live in `tests/Fixtures/articles/`. Serve them with `Http::fake([$url => fn () => Http::response(...)])` (a closure, so every request gets a fresh body).

## Public API (docs/api.md)

- `routes/api.php`, prefix `api/v1`, controllers in `App\Http\Controllers\Api`. Authenticated only by API Tokens (Sanctum personal access tokens, model `App\Identity\Infrastructure\ApiToken`; `sanctum.guard` is empty, so the session cookie never authenticates the API). Each route names its ability with `abilities:<ability>` (`App\Identity\Domain\ApiAbility`); add new abilities there and to docs/api.md.
- An API Token carries `workspace_id`: `CurrentWorkspace::id()` returns the token's Workspace for API requests (and still checks membership), so API controllers scope exactly like web ones.
- Errors under `api/*` are rendered by `App\Http\ApiErrors` as `{"error": {"code", "message", "fields"?}}`; throw the usual exceptions (`NotFoundHttpException`, `ValidationException`...).
- Provided Content: the API keeps it with `App\Ingestion\Application\KeepProvidedContent` (size limit `booksmart.fetch.max_bytes`) through `CaptureBookmark::handle(..., $keepProvidedContent)`, which skips the redirect lookup; `ArticleExtractor` reads it instead of fetching, also on Retry and Reprocess.
- The connect-extension flow (`/connect-extension`, `App\Identity\Application\ConnectExtension`) issues a Capture-only token to an https redirect address on `booksmart.api.connect_redirect_hosts`.
- Tests: create tokens through the settings page with `Tests\Support\ApiTokens::for($member, [...abilities])` and send each API call with `ApiTokens::client($token)->getJson(...)`, which resets the auth guards between requests of one test.

## Write side and read side (ADR-0005)

- **Writes** go through aggregates (Bookmark, Workspace): plain PHP classes with no Eloquent or framework dependency, loaded and saved by repositories. Invariants live in the aggregate, not in controllers, models or jobs.
- **Reads** (lists, Bookmark detail, Search, Usage) query the database directly and return DTOs / Inertia resources. They never load aggregates.

### Code layout per bounded context (follow `app/Identity/`)

- `Domain/`: the aggregate (`Workspace`), its value objects (`WorkspaceId`, `Role`) and the repository interface. Pure PHP: no `Illuminate\*` imports.
- `Infrastructure/`: repository implementations using the query builder (`DatabaseWorkspaceRepository`), bound in the context's service provider.
- `Application/`: one class per use case (`StartPersonalWorkspace`, `SwitchCurrentWorkspace`) that loads an aggregate, calls it and saves it.
- `Read/`: query classes returning readonly DTOs (`WorkspaceMemberships` → `WorkspaceSummary`).

## Workspace scoping (ADR-0002)

- Scope every tenant-owned read and write by `App\Identity\CurrentWorkspace::id()` (request-scoped; it checks the user is still a Member). Never take the Workspace id from request input.
- Return 404, not 403, for another Workspace's resources, so their existence is not revealed.
- Isolation tests: build the other tenant with `Tests\Support\WorkspaceFixture::create()`, `remember()` the values you create in it (titles, URLs, tags...), then `expect($response or $queryResult)->toHideWorkspace($other)`. See `tests/Feature/Identity/WorkspaceSwitcherTest.php`.
- `User::factory()` users get a personal Workspace (current, Owner), like a real sign-up.

## Owner-only routes

- Templates, Provider Credentials, Plugin settings, invitations, Members and Usage are Owner-only. Put their routes behind the `owner` middleware (`EnsureWorkspaceOwner`: Members get 403), or inside the `owner` group in `routes/settings.php`, and check `CurrentWorkspace::isOwner()` for anything shown conditionally.
- Add every Owner-only route to the `owner-only routes` dataset in `tests/Feature/Identity/OwnerOnlyRoutesTest.php`, so each one is tested against a Member.
- In the UI, show Owner-only links only when `currentWorkspace.role === 'owner'` (see `layouts/settings/layout.tsx`).
- People join a Workspace by accepting an invitation (`/invitations/{token}`): it creates the account when needed, even with self-hosted registration closed. A Workspace always keeps at least one Owner (the aggregate refuses to remove or demote the last one).

## Plugins (ADR-0006, ADR-0007)

`packages/contracts` (`booksmart/contracts`, MIT, strict semver) is the only public API for Plugins: extension points (`ContentExtractor`, `BookmarkSource`, `Transcriber`, `InputGuardrail`, `OutputGuardrail`), public domain events and the per-Workspace Plugin settings API. Nothing else in the core is public. The core itself is AGPL-3.0. First-party Plugins live in `packages/` as Composer path repositories.

## Testing rules (ADR-0011)

- Pest 4. Feature and browser tests (`tests/Feature`, `tests/Browser`) run against real PostgreSQL with pgvector (the `testing` database), never SQLite.
- Test through the public entry points only: HTTP API, Inertia routes and console commands. Assert what a user or Plugin author can observe (responses, Inertia props, Bookmark state, Search results, files, events delivered to a Plugin).
- Never mock repositories, aggregates, jobs or other internal code. Fake only the three outside boundaries: outbound HTTP (`Http::fake` with recorded fixtures), AI providers (`laravel/ai` fakes) and external processes (`Process::fake`).
- Queues run synchronously in tests, so one test can go from Capture to Ready.
- Every tenant-owned read route and Search gets a test proving another Workspace's data is hidden.
- Unit tests (`tests/Unit`) only for pure logic: the Processing state machine, Canonical URL normalisation, User Tag preservation on Reprocess, Chunking, rank fusion. No tautological tests.
- Browser tests use the Pest browser plugin (Playwright); one per main user flow. Build assets first (`vendor/bin/sail npm run build`) and make sure `public/hot` does not exist.

## Quality gates

Before considering work done, all of these must pass:

- `vendor/bin/sail test`
- `vendor/bin/sail bin pint --test`
- `vendor/bin/sail bin phpstan analyse --memory-limit=1G` (Larastan, level max; no baseline, no ignores)
- `vendor/bin/sail npm run types:check` and `vendor/bin/sail npm run check`
