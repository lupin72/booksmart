<?php

namespace Booksmart\Contracts\Guardrails;

/**
 * What a Guardrail knows about the Bookmark it checks.
 */
final readonly class GuardrailContext
{
    /**
     * @param  string  $workspaceLanguage  ISO 639-1 code every Digest of the Workspace is written in
     * @param  ?string  $contentLanguage  ISO 639-1 code of the Content's language, when known
     */
    public function __construct(
        public string $bookmarkId,
        public string $workspaceId,
        public string $url,
        public string $workspaceLanguage,
        public ?string $contentLanguage = null,
    ) {}
}
