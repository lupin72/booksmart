# Plugins extend the core only through `booksmart/contracts`

Plugins are Composer packages auto-discovered by Laravel. Their only public surface is `booksmart/contracts`, which holds the extension points (`ContentExtractor`, `BookmarkSource`, `Transcriber`, `InputGuardrail`, `OutputGuardrail`), the domain events, and per-Workspace encrypted plugin settings. `contracts` follows strict semver; nothing else in the core is a public API.

The repo is a monorepo with first-party plugins in `packages/` as Composer path repositories. The SaaS lives in a separate private repository that depends on the open-source core and extends it only through `contracts`. That proves the extension model holds. Self-hosted installs any plugin; the SaaS runs only first-party plugins, enabled per Workspace.
