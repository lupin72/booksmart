# booksmart/contracts

The only public API for Booksmart Plugins (ADR-0006 in the main repository): the extension points, the public Bookmark domain events and the per-Workspace Plugin settings API. A Plugin depends on this package and on nothing else of Booksmart. MIT licensed, so Plugins may use any licence (ADR-0007).

## Writing a Plugin

A Plugin is a Composer package with a Laravel service provider listed under `extra.laravel.providers`, so Laravel discovers it once installed:

```json
{
    "name": "acme/booksmart-plugin-example",
    "require": { "php": "^8.4", "booksmart/contracts": "^1.0" },
    "autoload": { "psr-4": { "Acme\\BooksmartExample\\": "src/" } },
    "extra": {
        "laravel": {
            "providers": ["Acme\\BooksmartExample\\ExampleServiceProvider"]
        }
    }
}
```

The provider tags one `Plugins\Plugin` descriptor:

```php
final class ExampleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ExamplePlugin::class], Plugin::class);
    }
}
```

The descriptor names the Plugin, lists its settings and declares its extensions:

```php
final class ExamplePlugin implements Plugin
{
    public function id(): string { return 'example'; }
    public function name(): string { return 'Example'; }
    public function description(): string { return 'Reads example.com pages.'; }

    public function settings(): array
    {
        return [Setting::secret('token', 'Access token')];
    }

    public function extensions(): Extensions
    {
        return new Extensions(
            contentExtractors: [ExampleExtractor::class],
            listeners: [BookmarkIndexed::class => [ExportBookmark::class]],
        );
    }
}
```

Owners enable, disable and configure each installed Plugin per Workspace (Settings → Plugins). Nothing a Plugin declares runs for a Workspace that has not enabled it. On the SaaS only allow-listed Plugins can be enabled.

### Extension points

| Contract                     | Declared as         | What it does                                                                                                                                                                                                                                              |
| ---------------------------- | ------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Ingestion\ContentExtractor` | `contentExtractors` | Extracts Content for the URLs it `claims()`; asked by descending `priority()` with the core's (the generic article extractor has priority 0). Fetch with `Http\GuardedHttpClient`; read `ExtractionRequest::$providedContent` first when set (since 1.2). |
| `Sources\BookmarkSource`     | `bookmarkSources`   | Reads an uploaded file into `SourceEntry`s for an Import; tags become User Tags, and an entry's `providedContent` (since 1.2) is read instead of fetching its URL.                                                                                        |
| `Ingestion\Transcriber`      | `transcriber`       | Transcribes audio chunks instead of the core's Transcriber.                                                                                                                                                                                               |
| `Guardrails\InputGuardrail`  | `inputGuardrails`   | Checks (and may clean) Content before Enrichment; can Flag the Bookmark.                                                                                                                                                                                  |
| `Guardrails\OutputGuardrail` | `outputGuardrails`  | Checks each Digest; can Flag the Bookmark or reject the Digest.                                                                                                                                                                                           |
| listeners of `Events\*`      | `listeners`         | Receive the public Bookmark events (`ShouldQueue` listeners run on the queue).                                                                                                                                                                            |
| `Exports\BookmarkExporter`   | `bookmarkExporters` | Writes a file of the Workspace's Bookmarks that Owners download from the Plugins settings page (since 1.1).                                                                                                                                               |

Public events: `BookmarkCaptured`, `ContentExtracted`, `BookmarkEnriched`, `BookmarkIndexed` (the Bookmark is Ready; carries it as a `ReadyBookmark` since 1.1), `BookmarkProcessingFailed`, `BookmarkProcessingResumed` (Retry or Reprocess), `BookmarkNoteEdited` (with the Note since 1.1), `BookmarkTagsEdited` (since 1.1) and `BookmarkDeleted` (remove anything kept about the Bookmark). Every event carries `bookmarkId` and `workspaceId`. A Plugin never reads Booksmart's storage: to export or mirror Bookmarks, keep your own copy from these events (see `booksmart/plugin-export-markdown`). When an Owner enables your Plugin, it receives `BookmarkIndexed` once for each Bookmark that is already Ready, so make that listener idempotent.

### Settings

Ask for `Plugins\PluginSettings` in the constructor of a declared class and call `forWorkspace($workspaceId)`: it returns the decrypted values that Workspace's Owners saved for your Plugin, and no other Plugin's. Settings are stored encrypted; secret ones are never shown again after they are saved.

## Versioning

This package follows [Semantic Versioning](https://semver.org) strictly, from 1.0.0:

- **Patch**: documentation and fixes that change no signature or behaviour a Plugin relies on.
- **Minor**: additions a Plugin may ignore: new classes, new events, new optional constructor parameters with defaults at the end of value objects, new methods on classes the core implements (`GuardedHttpClient`, `PluginSettings`).
- **Major**: anything else, notably a new method on an interface Plugins implement (`ContentExtractor`, `BookmarkSource`, `Transcriber`, the Guardrails, `Plugin`), a changed signature, a removed class, event or property.

Require it as `^1.1`. Changes are listed in [CHANGELOG.md](CHANGELOG.md).
