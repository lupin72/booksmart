## Agent skills

### Issue tracker

Issues and specs live in GitHub Issues on lupin72/booksmart, via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Default five-role vocabulary (needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix). See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `GLOSSARY.md` + `docs/adr/` at the repo root. See `docs/agents/domain.md`.

===

<laravel-boost-guidelines>
=== .ai/booksmart rules ===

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

Steps start on events but report back synchronously through Bookmarking's `ProcessingSteps` port; Bookmarking reaches other contexts only through port interfaces in its `Application/` that they implement (`ImportedContent`). See ADR-0013.

- **State machine**: `App\Bookmarking\Domain\Processing` (pure, unit-tested) with `ProcessingStep`, which knows each step's state, the state it starts from and the state it leads to. A new step is a new `ProcessingStep` case plus a `Bookmark::complete...()` method that records its event.
- **Events**: public domain events live in `booksmart/contracts` (`Booksmart\Contracts\Events\*`: `BookmarkCaptured`, `ContentExtracted`, `BookmarkEnriched`, `BookmarkIndexed` (Ready), `BookmarkProcessingFailed`). The Bookmark aggregate records them; `CaptureBookmark` and `ProcessingSteps` dispatch them after saving. React to one with `Event::listen()` in your context's service provider; never edit another context's provider.
- **A step job** extends `App\Bookmarking\Application\ProcessingStepListener` (a queued listener): implement `step()` and `perform($bookmark, $steps)`, end `perform()` with the matching `ProcessingSteps::complete...()`, and throw `ProcessingStepFailed('reason for the Member')` when retrying cannot help. The base class skips work that is not due (idempotency), retries other exceptions (`booksmart.processing.tries`/`backoff`) and then fails the step. Existing steps: `App\Ingestion\Application\ExtractContent` (on `BookmarkCaptured`), `App\Enrichment\Application\EnrichBookmark` (on `ContentExtracted`) and `App\Search\Application\IndexBookmark` (on `BookmarkEnriched`). Work that is not a Processing state (e.g. exports) is a plain listener of `BookmarkIndexed`, which means Ready.
- **Retry and Reprocess**: `Bookmark::retry()` puts a Failed Bookmark back to Pending, resuming at its failed step (`Processing::$resumeAt`, column `bookmarks.resume_step`) once it has a Processing slot; `Bookmark::reprocess()` puts a Ready or Failed one back to Pending. Both record `BookmarkProcessingResumed(step, reprocess)`, so **every step job must also listen to `BookmarkProcessingResumed`** and to `WaitingBookmarkLetIn` (`Event::listen([ContentExtracted::class, BookmarkProcessingResumed::class, WaitingBookmarkLetIn::class], EnrichBookmark::class)`); the base listener does not even queue either event when it names another step (`shouldQueue()`). A retried step must not redo earlier steps' work (read their stored results).
- **Concurrency per Workspace**: a Workspace has at most `booksmart.processing.concurrency_per_workspace` (default 3) Bookmarks in active Processing (the state of any `ProcessingStep`). `ProcessingSteps::begin()` starts a Pending Bookmark only through `ProcessingLine::startOrWait()` (a PostgreSQL advisory lock per Workspace); otherwise it stays Pending in `processing_line`. When a Bookmark becomes Ready or Failed, `LetWaitingBookmarksIn` lets the longest-waiting ones in by dispatching the internal `WaitingBookmarkLetIn(step)` event (the first step, or the one a Retry resumes). A new final event that ends Processing (e.g. after an Indexing step) must also be added to `LetWaitingBookmarksIn`'s listeners in `BookmarkingServiceProvider`. Retry waits in the same line. **Stale steps**: `booksmart:fail-stale-processing` (every 15 minutes) Fails Bookmarks left in a step longer than `booksmart.processing.stale_after_minutes` (default 6 hours; its job was lost with a worker), which frees the slot; the Member can Retry.
- **Tags**: `Bookmark::tag()` (add or confirm → User Tag) and `untag()` (remove; remembered in `bookmark_removed_tags` so Enrichment never suggests it again). `completeEnrichment()` drops Suggested Tags that are User Tags or removed tags. `bookmark_tags.kind` is `user` or `suggested`. Member changes to one Bookmark go through `App\Bookmarking\Application\WorkspaceBookmarks::change($workspaceId, $bookmarkId, fn (Bookmark $b) => ...)` (Workspace-scoped; dispatches the events). **Concurrency**: the Bookmark is saved optimistically (`bookmarks.version`; `BookmarkChangedMeanwhile` when someone saved it since it was loaded); `ProcessingSteps` and `WorkspaceBookmarks::change()` reload and apply the change again (`ConcurrentChanges::reapply()`), so a step never overwrites a Member's tags, favourite, read state or Note and vice versa. Load-change-save a Bookmark only inside `reapply()` (see `tests/Feature/Bookmarking/ConcurrentEditsTest.php`).
- **Extraction**: implement `Booksmart\Contracts\Ingestion\ContentExtractor`; the core tags its own (`$this->app->tag([PdfExtractor::class], ContentExtractor::class)`), Plugins declare theirs in their `Extensions` (see Plugins below). `App\Ingestion\Application\ContentExtractors` asks the core's and the enabled Plugins' extractors by descending `priority()`; the generic `ArticleExtractor` has priority 0 and claims everything. Throw `ExtractionFailed('reason')` for a clear failure.
- **Quick Capture** (`GET /capture`, bookmarklet and PWA share target): Captures at once only when the request cannot come from another site (`Sec-Fetch-Site` `none`/`same-origin`, or the Member's own bookmarklet, whose address is a signed route with `member`); otherwise it renders `bookmarks/confirm-capture`, which posts `bookmarks.store`.
- **Capture and redirects**: `CaptureBookmark` does no network I/O (it only normalises the URL), so it returns at once. `ExtractContent` follows the redirects first (`GuardedHttpClient::finalUrl()`, skipped with Provided Content) and calls `ProcessingSteps::followRedirect()`: the Bookmark takes the Canonical URL of the page it leads to, or Fails at Extracting with a reason naming the Bookmark of the Workspace that already has it.
- **Fetching**: always through `Booksmart\Contracts\Http\GuardedHttpClient` (SSRF checks after DNS and on every redirect, size/time/redirect limits from `config('booksmart.fetch')`). A response over the size limit throws `ResponseTooLarge` (a `FetchFailed` carrying `maxBytes`), before the body is read when `Content-Length` announces it, and otherwise as soon as the body goes over the limit (cURL writes into `CappedBody`, which cuts the transfer; tested against a real local server in `tests/Feature/Ingestion/GuardedFetchStreamingTest.php`). In tests DNS is faked by `Tests\Support\FakeDns` (`FakeDns::point('host', '10.0.0.5')`) and stray HTTP requests are refused.
- **Video and audio** (ADR-0012): `MediaExtractor` (priority 50, hosts and file extensions in `config('booksmart.media')`) reads metadata with `YtDlp`, refuses live streams and over-long recordings, then throws `ExtractionContinuesInBackground` (the Bookmark stays Extracting) and dispatches `TranscribeRecording` (download + `Ffmpeg` split) → a `Bus::batch` of `TranscribeAudioChunk` jobs through the `Booksmart\Contracts\Ingestion\Transcriber` contract (`Transcribers::for($workspaceId)`: an enabled Plugin's Transcriber, else the core's `AiTranscriber`, which pays with the Workspace's Groq or OpenAI Provider Credentials first; on the SaaS without them the chunk throws `ExtractionFailed` and the Bookmark Fails with that reason). When the batch is done, `TranscriptReady` re-runs `ExtractContent`, which stitches the chunks in order. Chunk Transcripts live in `audio_chunks` until stitched, so a re-run only transcribes the missing ones; audio is deleted on success and failure. Download and chunk jobs run on the `media` queue (`booksmart.media.queue`), served by Horizon's `supervisor-media` on the `redis-media` connection with hour-long timeouts; in tests drain it with `queue:work --queue=default,media`. yt-dlp and ffmpeg are in the Sail image (`docker/8.4/Dockerfile`) and CI. The self-hosting image (`Dockerfile`, `deploy/compose.yaml`, docs/self-hosting.md) has them too, plus the Claude Code CLI and pdftotext. In tests fake them with `Process::fake` closures that write the files (see `tests/Feature/Ingestion/MediaBookmarkTest.php`) and the Transcriber with `Transcription::fake()`.
- **Over-long Content**: `App\Enrichment\Application\PartSummaries` splits Content longer than `booksmart.enrichment.max_content_characters` (`ContentParts`), summarises each part with `PartSummaryAgent`, and the Digest is written from the part summaries. Fake it with `PartSummaryAgent::fake()`.
- **Enrichment**: the prompt is built by `App\Enrichment\Domain\DigestPrompt` (Content only in the message, inside `<content>` delimiters it cannot close; no tools on `DigestAgent`). Templates and the Workspace Language come from `App\Enrichment\Domain\Templates` (`DatabaseTemplates`: every version of each Workspace Template, seeded from `DefaultTemplates` on first use; Owners revise them with `ReviseTemplate`, which never triggers Reprocess). Each Digest stores the Template's Content Type and version (`digests.template_content_type`, `template_version`) and its Custom Fields; `App\Enrichment\Read\OutOfDateDigests` finds the Digests produced by an older version.
- **AI providers (ADR-0003)**: Enrichment prompts through `App\Enrichment\Application\EnrichmentModel`, which picks the provider: the Workspace's Provider Credentials first (Anthropic, else OpenAI); on the SaaS nothing else (the step Fails with a clear reason); self-hosted falls back to `booksmart.enrichment.provider` (e.g. `claude-code`) and, on a rate limit, `booksmart.enrichment.fallback_provider`. A rejected subscription token raises `SubscriptionTokenRejected` (Identity emails the Instance Admin, at most hourly) and Fails the step. `ClaudeSubscriptionPolicy` refuses `claude-code` at boot on the SaaS. For embeddings or transcription with a Workspace's own key, get `App\Identity\Read\ProviderCredentials::providerConfig($workspaceId, AiProvider::OpenAI)` and pass `[Ai::build($config)->name()]` as the provider. In tests, fake the agent and branch on `$provider->driver()` in the fake closure.
- **Usage**: `App\Enrichment\Application\RecordUsage` listens to laravel/ai's `AgentPrompted`, `EmbeddingsGenerated` and `TranscriptionGenerated` and stores one `usage_records` row per successful AI call (provider driver, model, tokens as reported). It attributes the call to `App\Bookmarking\Application\ProcessingScope::current()`: every `ProcessingStepListener` runs inside one, and jobs dispatched from inside inherit it (hidden Context). Work outside a step listener (e.g. `booksmart:reembed`) wraps its AI calls in `ProcessingScope::run($workspaceId, $bookmarkId, 'indexing', fn () => ...)`; calls outside any scope are not recorded. Make AI calls through laravel/ai so they are counted. The Owner-only page is `settings/usage` (`App\Enrichment\Read\UsageTotals`).
- **Search** (ADR-0004, ADR-0008): `IndexBookmark` splits the Content into ~500-token Chunks (`App\Search\Domain\Chunking`, pure), embeds each Chunk and the title + summary through `App\Search\Application\EmbeddingModel` (provider `config('ai.default_for_embeddings')` with its default embeddings model, dimensions from `config('booksmart.search.embeddings.dimensions')`; the Workspace's OpenAI Provider Credentials when the provider is an OpenAI one, required on the SaaS unless it is Ollama) and replaces the rows in `search_documents` and `chunks` (`SearchIndex`); every vector records its model. Full-text vectors are generated columns with the `simple` configuration. `App\Search\Read\SearchBookmarks` (route `search`) ranks by vector similarity (only vectors of the current model, and only those at least `booksmart.search.min_similarity` close: an unrelated query returns nothing) and by full text, fuses them with `RankFusion` (reciprocal ranks, k = 60, pure) and returns each Bookmark with its best Chunk; if the query cannot be embedded it searches by words only. `booksmart:reembed` recomputes the vectors of another model. The vector columns are sized by `dimensions` at migration time. In tests `Embeddings::fake()` is on by default (`Tests\TestCase`); use `Tests\Support\ConceptEmbeddings::fake([...])` to tell meaning from words and `Tests\Support\ArticlePage::capture()` for quick article Bookmarks. Note that laravel/ai keeps recorded embedding prompts across `Embeddings::fake()` calls: record in your own fake closure when a test needs a fresh count.
- **PDFs**: `PdfExtractor` (priority 10) claims `.pdf` addresses; `ArticleExtractor` hands it any other response that is a PDF (`PdfExtractor::isPdf()`). `Poppler` runs `pdfinfo` and `pdftotext` (in the Sail image and CI); `OriginalFiles` keeps the original on `config('booksmart.pdf.disk')` under `workspaces/{workspace}/bookmarks/{bookmark}/` and in `bookmark_originals`, read by `App\Ingestion\Read\Originals` and downloaded from `bookmarks.original` (Workspace-scoped, 404 otherwise). In tests fake the tools with `Process::fake(['*pdfinfo*' => ..., '*pdftotext*' => ...])` and the disk with `Storage::fake('local')` (see `tests/Feature/Ingestion/PdfBookmarkTest.php`).
- **Favourite, read state and Note**: Member-owned fields of the Bookmark aggregate (`markFavourite()`, `markRead()`, `editNote()`; columns `bookmarks.is_favourite`, `is_read`, `note`), kept by Reprocess. Changing the Note records the public `BookmarkNoteEdited` event (with the Note) and adding, confirming or removing a tag records `BookmarkTagsEdited` (with the tags): listen to them to refresh anything built from them (exports); read it with `App\Bookmarking\Read\Notes`. Search keeps the Note in `search_documents.note` (full text, weight B) through `IndexNote` and the Indexing step. The list's filters (`tag`, `type`, `favourite`, `read`, `state` query parameters) are `App\Bookmarking\Read\BookmarkFilters`, applied by `BookmarkList::inWorkspace()`; the Search route takes the same parameters and narrows the fused ranking with `BookmarkList::narrow()` before the result limit.
- **Guardrails** (ADR-0009): `EnrichBookmark` runs the input chain on the Content before building the prompt and the output chain on each Digest the model returns (`App\Enrichment\Application\Guardrails`). Implement `Booksmart\Contracts\Guardrails\InputGuardrail` (return `InputCheck::pass($content)` or `::flag($content, 'reason')`; cleaning = returning changed Content) or `OutputGuardrail` (`OutputCheck::pass()`, `::flag('reason')`, or `::invalid('reason')`: asked once more, then Failed at Enriching) The core tags its own (`$this->app->tag([MyGuardrail::class], OutputGuardrail::class)`); Plugins declare theirs in their `Extensions`. Chains run the core's in tag order (`DigestSchema` heads the output chain), then the enabled Plugins'. Hits are joined into the Bookmark's flag reason (`Bookmark::flagReason()`, set by `completeEnrichment()`; null clears it); Flagged is a mark, not a Processing state.
- **Detail page**: `BookmarkController@show` composes one read model per context (`BookmarkDetails`, `Contents`, `Digests`, `Originals`).
- **Hard delete** (`bookmarks.destroy`, any Member): `DeleteBookmark` → `Bookmark::delete()` records the public `BookmarkDeleted` event; the repository deletes the `bookmarks` row and **every table with a `bookmark_id` must reference `bookmarks` with `cascadeOnDelete()`** (or, like `usage_records`, be cleaned by a `BookmarkDeleted` listener: Usage keeps its tokens with `bookmark_id` set to null). Stored files go in `BookmarkDeleted` listeners of the context that wrote them (`ForgetDeletedBookmark`: originals and audio). Jobs still queued for a deleted Bookmark must do nothing (`TranscribeRecording` and `TranscribeAudioChunk` check their own rows first). `BookmarkDeleted` also frees a Processing slot. `tests/Feature/Bookmarking/HardDeleteTest.php` checks every `bookmark_id` table through `Tests\Support\StoredRows`, so a new table is covered automatically.
- **Workspace deletion and export** (Owner-only, `settings/workspace`): `DeleteWorkspace` (password confirmed) dispatches the internal `App\Identity\Application\WorkspaceDeleting` synchronously first: Bookmarking deletes every Bookmark one by one (so `BookmarkDeleted` reaches every context and Plugin) and Ingestion removes `workspaces/{workspace}/bookmarks/`; then the `workspaces` row is deleted and **every tenant table must reference `workspaces` with `cascadeOnDelete()`** (`StoredRows::ofWorkspace()` checks all `workspace_id` tables). A context that keeps files per Workspace listens to `WorkspaceDeleting`. Members whose current Workspace it was move to another one, or get a new personal Workspace. `RequestWorkspaceExport` queues `ExportWorkspace`, which zips `workspace.json`, `bookmarks/{id}.json` (from the read models of each context) and `originals/{id}/{filename}` to `config('booksmart.exports.disk')`, and emails the Owner a signed link (`workspace-exports.download`, valid `booksmart.exports.link_ttl_minutes`, Owners of that Workspace only); `booksmart:prune-exports` (hourly) deletes expired archives. Notes are not exported yet (they do not exist): add them to `ExportWorkspace` when they do.
- **Tests**: to observe Pending, set `config(['queue.default' => 'database'])` and run the worker with `$this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])`; recorded pages live in `tests/Fixtures/articles/`. Serve them with `Http::fake([$url => fn () => Http::response(...)])` (a closure, so every request gets a fresh body).

## Public API (docs/api.md)

- `routes/api.php`, prefix `api/v1`, controllers in `App\Http\Controllers\Api`. Authenticated only by API Tokens (Sanctum personal access tokens, model `App\Identity\Infrastructure\ApiToken`; `sanctum.guard` is empty, so the session cookie never authenticates the API). Each route names its ability with `abilities:<ability>` (`App\Identity\Domain\ApiAbility`); add new abilities there and to docs/api.md.
- An API Token carries `workspace_id`: `CurrentWorkspace::id()` returns the token's Workspace for API requests (and still checks membership), so API controllers scope exactly like web ones.
- Errors under `api/*` are rendered by `App\Http\ApiErrors` as `{"error": {"code", "message", "fields"?}}`; throw the usual exceptions (`NotFoundHttpException`, `ValidationException`...).
- Provided Content: the API keeps it with `App\Ingestion\Application\KeepProvidedContent` (size limit `booksmart.fetch.max_bytes`) through `CaptureBookmark::handle(..., $keepProvidedContent)` (Extraction then skips the redirect lookup); `ArticleExtractor` reads it instead of fetching, also on Retry and Reprocess.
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

`packages/contracts` (`booksmart/contracts`, MIT, strict semver from 1.0.0, CHANGELOG in the package) is the only public API for Plugins: extension points (`ContentExtractor`, `BookmarkSource`, `Transcriber`, `InputGuardrail`, `OutputGuardrail`), public domain events (`Booksmart\Contracts\Events\*`) and the per-Workspace Plugin settings API (`Plugins\PluginSettings`). Nothing else in the core is public. The core itself is AGPL-3.0. Changing anything in `packages/contracts/src` follows its README's semver rules: a new method on an interface Plugins implement, a changed signature or a removed event is a major version; record every change in its CHANGELOG.

### Writing a Plugin

- **Package**: `packages/<name>/` with a `composer.json` (`booksmart/plugin-<name>`, requires `booksmart/contracts: ^1.0`, PSR-4 `Booksmart\Plugins\<Name>\`, `extra.laravel.providers` naming its service provider). The root `composer.json` already has the `packages/*` path repository: add `"booksmart/plugin-<name>": "*@dev"` to `require` and run `vendor/bin/sail composer update booksmart/plugin-<name>`. Laravel discovers the provider; nothing in `app/` changes.
- **Service provider**: only `$this->app->tag([MyPlugin::class], Plugin::class);` in `register()`.
- **Descriptor** (`Booksmart\Contracts\Plugins\Plugin`): a stable `id()` (lower-case, dashes; settings are kept under it), `name()`, `description()`, `settings()` (`Setting::text()` / `Setting::secret()`) and `extensions()`, a `Plugins\Extensions` listing class names: `contentExtractors`, `bookmarkSources`, `transcriber`, `inputGuardrails`, `outputGuardrails` and `listeners` (`[BookmarkIndexed::class => [MyListener::class]]`; a listener implementing `ShouldQueue` is queued). Never `Event::listen()` or tag extension points yourself: the core runs declared classes only for Workspaces that enabled the Plugin.
- **Data from the core**: a Plugin never reads the core's tables. `BookmarkIndexed` carries the Ready Bookmark (`Events\ReadyBookmark`: metadata, tags, Note, Digest with Custom Fields; built by `App\Bookmarking\Read\ReadyBookmarks` in `ProcessingSteps::completeIndexing()`), `BookmarkNoteEdited` the Note and `BookmarkTagsEdited` the tags: keep your own copy from them in your own table (migrations loaded by your service provider; key it by `bookmark_id`/`workspace_id` and forget rows on `BookmarkDeleted`). See `packages/plugin-export-markdown`.
- **Exports**: a `Exports\BookmarkExporter` declared in `bookmarkExporters` is offered on Settings → Plugins to Owners of Workspaces that enabled the Plugin and downloaded from `plugins.exports.download` (`settings/plugins/{plugin}/exports/{exporter}`, Owner-only; `App\Identity\Read\PluginExports`). The Obsidian export (`booksmart/plugin-export-markdown`, id `export-markdown`) is the example: one Markdown note per Ready Bookmark, file name fixed the first time the Bookmark is Ready.
- **Settings**: inject `PluginSettings` into a declared class's constructor and call `forWorkspace($workspaceId)` (decrypted values of this Plugin only). Values are stored encrypted in `workspace_plugins` (Identity: `WorkspacePluginRepository`, `PluginsOverview`; secrets are never sent back to the browser).
- **Boundary**: a Plugin uses `Booksmart\Contracts\*` and Laravel, never `App\*` (`tests/Unit/PluginBoundaryTest.php`). It fetches through `GuardedHttpClient` and makes AI calls through laravel/ai.
- **Core side**: `App\Identity\Read\InstalledPlugins` (tagged descriptors, `extensions($contract)`, SaaS allow-list `booksmart.plugins.saas_allowed` / `BOOKSMART_SAAS_PLUGINS`), `EnabledPlugins` (`isEnabled()`, `extensionsFor($extensions, $workspaceId)`) and `App\Identity\PluginsServiceProvider` (per-Plugin `PluginSettings`, gated listeners). Owners use Settings → Plugins (`plugins.index`, `plugins.enabled.update`, `plugins.settings.update`, all Owner-only); Plugins are disabled until enabled, except those in `booksmart.plugins.enabled_by_default` (`import`, `social`), which a Workspace has until an Owner disables them (`workspace_plugins.enabled` is null until an Owner chooses; `InstalledPlugins::isEnabledByDefault()`). Members Import a file through an enabled `BookmarkSource` with `POST imports` (`source` = `"{plugin id}/{source id}"`, `file`).
- **Import** (Bookmarking): `StartImport` reads the file once through the Source (a `SourceUnreadable` is a validation error on `file`; entries are counted), keeps it with `ImportFiles` (`booksmart.imports.disk`, `imports/{workspace}/{import}`, deleted when the Import ends or the Workspace is deleted) and saves an `Import` aggregate (`imports` table: Running → Finished or Failed with a reason; counts Captured, already saved, invalid). `ContinueImport` (queue `booksmart.imports.queue`, `imports`, served by Horizon after `default`) Captures the next batch (`batch_size` entries, at most `batch_seconds`) and queues itself again; the count of entries done is where the next batch starts. Each entry goes through `CaptureBookmark::handle(..., userTags:, read:, importId:)`, which saves User Tags and read state with the new Bookmark before Processing starts (no race with step saves). Bookmarks an Import Captured carry `bookmarks.import_id`, and the Processing line lets Bookmarks Captured by hand in before them, so a large Import never delays a new Capture beyond the concurrency limit. The Bookmarks page shows `imports` (`App\Bookmarking\Read\Imports`, latest three, polled while one runs). In tests, keep jobs queued (`queue.default` = `database`) and run them with `Tests\Support\Imports::run()`.
- **Import Plugin** (`packages/plugin-import`, id `import`): `netscape-html` (`NetscapeBookmarksSource`: browser exports; folder names, except the browser's own top-level folders, and the `TAGS` attribute become tags) and `pocket` (`PocketExportSource`: the export ZIP of CSV files, read in place, one CSV, or the older `ril_export.html`; `|`-separated tags, `archive` = read). A new file format is a new `BookmarkSource` listed in a Plugin's `Extensions` (recorded exports in `tests/Fixtures/imports/`, tests in `tests/Feature/Plugins/ImportPluginTest.php`).
- **Provided Content from Plugins** (contracts 1.2): `ExtractionRequest::$providedContent` carries the HTML a Bookmark was Captured with (API/browser extension or Import), so a Plugin's extractor reads it instead of fetching. A Source that holds an entry's Content gives it as `SourceEntry::$providedContent`; `ContinueImport` keeps it through the `App\Bookmarking\Application\ImportedContent` port (implemented by Ingestion's `KeepImportedContent`, same size limit; too large = Captured by URL alone).
- **Social Plugin** (`packages/plugin-social`, id `social`, ADR-0010: no scraping): `XPostExtractor` reads X/Twitter status URLs from public oEmbed (`publish.x.com/oembed`, no token); `InstagramPostExtractor` reads Instagram posts/reels from Meta's `instagram_oembed` with the Workspace's secret setting `instagram_access_token`, and without it Fails with a reason pointing to the browser extension or archive Import (nothing fetched). Both read Provided Content first (`Post::fromHtml`: embed blockquotes, X's `tweetText`, else `og:description`) and give Content Type post. Sources `x-archive` (ZIP or `data/like.js`/`bookmark.js`; liked posts' `fullText` becomes Provided Content) and `instagram-archive` (ZIP or `saved_posts.json`/`liked_posts.json`; addresses only). Fixtures in `tests/Fixtures/social/` (X oEmbed recorded live; Instagram oEmbed and archives hand-made from the real formats), tests in `tests/Feature/Plugins/SocialPluginTest.php`.
- **Tests**: the fixture Plugin (`packages/plugin-fixture`, a dev dependency) implements every extension point; feature tests enable it through the settings routes and drive it through Capture, Processing and Import (`tests/Feature/Plugins/`). Test a new Plugin the same way: through the app's routes, with the three outside boundaries faked.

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

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `vendor/bin/sail composer show --direct` to list direct dependencies with versions, or `vendor/bin/sail composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== sail rules ===

# Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `vendor/bin/sail artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/sail bin pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
