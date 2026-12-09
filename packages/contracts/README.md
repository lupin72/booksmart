# booksmart/contracts

The only public API for Booksmart Plugins: extension points (`ContentExtractor`, `BookmarkSource`, `Transcriber`, `InputGuardrail`, `OutputGuardrail`), the public Bookmark domain events and the per-Workspace Plugin settings API. See ADR-0006 in the main repository.

The package follows strict semantic versioning and is MIT licensed, so Plugins may use any licence (ADR-0007). Extension points: `Ingestion\ContentExtractor` (with `Http\GuardedHttpClient` for fetching; it throws `Http\FetchFailed`, or its subclass `Http\ResponseTooLarge` past the size limit), `Ingestion\Transcriber`. Public events: `Events\BookmarkCaptured`, `ContentExtracted`, `BookmarkEnriched`, `BookmarkIndexed` (Ready), `BookmarkProcessingFailed`, `BookmarkProcessingResumed` (Retry or Reprocess), `BookmarkDeleted` (hard delete: remove anything kept about the Bookmark).
