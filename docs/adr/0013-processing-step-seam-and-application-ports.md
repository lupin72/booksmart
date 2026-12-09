# Processing steps report to Bookmarking through a synchronous seam

Amends ADR-0005. Contexts still trigger each other only through domain events: a Processing step starts on the previous step's event. But a step does not report its result with an event of its own. It calls `App\Bookmarking\Application\ProcessingSteps` synchronously (`begin()`, `followRedirect()`, `completeExtraction()`, `completeEnrichment()`, `completeIndexing()`, `fail()`), usually through the `ProcessingStepListener` base class. `ProcessingSteps` is an application port that Bookmarking publishes to the other contexts. Bookmarking owns the Bookmark aggregate and its Processing state machine, so only Bookmarking may move a Bookmark from one state to the next. A synchronous call lets the aggregate refuse a transition that is not due, and lets the step fail on the spot, with a reason the Member can read (for example, a redirect that leads to an already saved page). With an event, the step would only learn about a refused transition after it had finished.

The reverse direction works the same way. When a Bookmarking use case needs work that another context owns, Bookmarking declares an interface in its own `Application/` and the owning context implements and binds it. `ImportedContent` is one: `ContinueImport` hands an Import entry's HTML to Ingestion's `KeepImportedContent` before Processing starts, so the HTML is not lost. Neither side reads or writes the other's tables.

## Consequences

- Ingestion, Enrichment and Search depend on `App\Bookmarking\Application` (`ProcessingSteps`, `ProcessingStepListener`, `BookmarkUnderProcessing`, `ProcessingStepFailed`, `ProcessingScope`) and on `App\Bookmarking\Domain\ProcessingStep` / `BookmarkMetadata`. They depend on nothing else in Bookmarking, and Bookmarking does not depend on them.
- A new cross-context need from Bookmarking is a new port interface in `App\Bookmarking\Application`, bound in the implementing context's service provider. It is never a direct call into that context's classes.
- These ports are internal. Plugins still see only `booksmart/contracts` (ADR-0006).
