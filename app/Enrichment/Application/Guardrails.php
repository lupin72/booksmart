<?php

namespace App\Enrichment\Application;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\PluginExtension;
use Booksmart\Contracts\Guardrails\DigestDraft;
use Booksmart\Contracts\Guardrails\GuardrailContext;
use Booksmart\Contracts\Guardrails\InputGuardrail;
use Booksmart\Contracts\Guardrails\OutputGuardrail;

/**
 * The input and output Guardrail chains around Enrichment (ADR-0009): the
 * core's InputGuardrails and OutputGuardrails (tagged in the container, in
 * that order), then those of the Plugins the Bookmark's Workspace enabled.
 */
final readonly class Guardrails
{
    /**
     * @param  list<PluginExtension<InputGuardrail>>  $input
     * @param  list<PluginExtension<OutputGuardrail>>  $output
     */
    public function __construct(
        private array $input,
        private array $output,
        private EnabledPlugins $enabledPlugins,
    ) {}

    /**
     * Run the input chain: the Content to enrich and why to Flag the Bookmark.
     */
    public function screenContent(string $content, GuardrailContext $context): ScreenedContent
    {
        $reasons = [];

        foreach ($this->enabledPlugins->extensionsFor($this->input, WorkspaceId::fromString($context->workspaceId)) as $guardrail) {
            $check = $guardrail->check($content, $context);
            $content = $check->content;

            if ($check->flagReason !== null) {
                $reasons[] = $check->flagReason;
            }
        }

        return new ScreenedContent($content, $reasons);
    }

    /**
     * Run the output chain. It stops at the first Guardrail that finds the
     * Digest invalid, so later ones only see a Digest that has its shape.
     */
    public function reviewDigest(DigestDraft $digest, string $content, GuardrailContext $context): DigestReview
    {
        $reasons = [];

        foreach ($this->enabledPlugins->extensionsFor($this->output, WorkspaceId::fromString($context->workspaceId)) as $guardrail) {
            $check = $guardrail->check($digest, $content, $context);

            if ($check->invalidReason !== null) {
                return new DigestReview($check->invalidReason, $reasons);
            }

            if ($check->flagReason !== null) {
                $reasons[] = $check->flagReason;
            }
        }

        return new DigestReview(null, $reasons);
    }
}
