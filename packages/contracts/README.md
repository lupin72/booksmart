# booksmart/contracts

The only public API for Booksmart Plugins: extension points (`ContentExtractor`, `BookmarkSource`, `Transcriber`, `InputGuardrail`, `OutputGuardrail`), the public Bookmark domain events and the per-Workspace Plugin settings API. See ADR-0006 in the main repository.

The package follows strict semantic versioning and is MIT licensed, so Plugins may use any licence (ADR-0007). Extension points: `Ingestion\ContentExtractor` (with `Http\GuardedHttpClient` for fetching), `Guardrails\InputGuardrail` and `Guardrails\OutputGuardrail` (tag them in the container; a hit Flags the Bookmark, an invalid Digest is retried once). Public events: `Events\BookmarkCaptured`, `ContentExtracted`, `BookmarkEnriched`, `BookmarkProcessingFailed`.
