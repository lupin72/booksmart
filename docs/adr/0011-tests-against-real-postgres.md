# Tests run against real PostgreSQL, no repository mocks

All feature and end-to-end tests (Pest 4, browser tests via Playwright) run against PostgreSQL with pgvector, not SQLite, because Search, vector columns and tenancy scoping depend on Postgres behaviour. Repositories are never mocked. AI providers are faked with `laravel/ai` fakes, and outbound HTTP replays recorded fixtures (pages, PDFs, audio). Unit tests exist only where there is real logic (value objects, the Processing state machine, Canonical URL normalisation); tests that only restate the implementation are not written.
