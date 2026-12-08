# Guardrails flag Bookmarks instead of blocking them

Content is untrusted, so it can carry a prompt injection. Defences: Content is clearly delimited from instructions, Enrichment runs with no tools (WebSearch disabled even on `claude-code`), input and output Guardrail chains run around the model, and the Digest must validate against its schema (one retry, then `Failed`). A Guardrail hit marks the Bookmark Flagged with a reason instead of rejecting it. With no tools exposed, the worst outcome of an injection is a wrong Digest, so hiding the user's own save would cost more than it protects.
