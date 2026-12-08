# Claude subscription only for self-hosted; SaaS is bring-your-own-key

Enrichment goes through `laravel/ai`, so the provider is configuration. The `claude-code` driver (a personal Claude subscription via the Claude Code CLI) is allowed only on self-hosted installations: Anthropic does not allow routing other people's requests through subscription credentials, and the driver supports a single token per installation. On the SaaS, each Workspace supplies its own Provider Credentials (stored encrypted); a platform-paid key is a possible later addition, not built now.

## Consequences

- The `claude-code` driver produces text only. Embeddings and transcription always need another provider, even on self-hosted.
- Self-hosted may fall back from `claude-code` to an Anthropic API key when the subscription limit is hit.
- The Claude Code CLI must be present on queue workers of self-hosted images.
