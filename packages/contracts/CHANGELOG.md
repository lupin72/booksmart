# Changelog

All notable changes to `booksmart/contracts`. The package follows [Semantic Versioning](https://semver.org); see the README for what counts as a breaking change.

## 1.0.0 (2026-12-09)

First stable release.

- Plugins: `Plugins\Plugin` (the descriptor a Plugin tags in the container), `Plugins\Extensions`, `Plugins\Setting` and `Plugins\PluginSettings` (per-Workspace, encrypted settings).
- Extension points: `Ingestion\ContentExtractor` (with `ExtractionRequest`, `ExtractedContent`, `ExtractionFailed`), `Ingestion\Transcriber` (with `TranscriptionRequest`, which names the Workspace), `Sources\BookmarkSource` (with `SourceFile`, `SourceEntry`, `SourceUnreadable`), `Guardrails\InputGuardrail` and `Guardrails\OutputGuardrail` (with `InputCheck`, `OutputCheck`, `DigestDraft`, `GuardrailContext`).
- Fetching: `Http\GuardedHttpClient`, `Http\FetchedResponse`, `Http\FetchFailed`, `Http\ResponseTooLarge`.
- Public events (`Events\BookmarkEvent`): `BookmarkCaptured`, `ContentExtracted`, `BookmarkEnriched`, `BookmarkIndexed`, `BookmarkProcessingFailed`, `BookmarkProcessingResumed`, `BookmarkNoteEdited`, `BookmarkDeleted`.
- `ContentType`.
