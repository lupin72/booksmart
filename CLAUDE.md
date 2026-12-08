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

Processing (`Pending → Extracting → Enriching → Ready`, or `Failed(step, reason)`) is driven by events: each step is an idempotent queued job triggered by the previous step's domain event, not a fixed job chain.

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
