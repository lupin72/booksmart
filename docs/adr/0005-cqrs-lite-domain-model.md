# Pure aggregates for writes, direct queries for reads

Aggregates (Bookmark, Workspace) are plain PHP with no Eloquent dependency, loaded and saved through repositories; they own the invariants (Processing states, User Tags surviving Reprocess, Canonical URL uniqueness). Reads (lists, Search, dashboards) query the database directly and return DTOs/Inertia resources, skipping the domain model. Full DDD with mappers on the read side, and Eloquent models as entities, were both rejected: the first costs too much for reads, the second ties invariants to persistence.

Bounded contexts: Bookmarking, Ingestion, Enrichment, Search, Identity/Tenancy. They communicate through domain events; each Processing step is an idempotent queued job triggered by the previous step's event, not a fixed job chain.

Amended by ADR-0013: steps report their result to Bookmarking through the synchronous `ProcessingSteps` port, and Bookmarking reaches other contexts through port interfaces they implement.
