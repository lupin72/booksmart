<?php

namespace Booksmart\Contracts\Plugins;

/**
 * What a Plugin is and what it adds to Booksmart. Every Plugin has exactly
 * one, tagged in the service provider Laravel discovers from its
 * composer.json (`extra.laravel.providers`):
 *
 *     public function register(): void
 *     {
 *         $this->app->tag([AcmePlugin::class], Plugin::class);
 *     }
 *
 * Owners enable, disable and configure each Plugin per Workspace. Nothing a
 * Plugin declares in `extensions()` runs for a Workspace that has not
 * enabled it: its ContentExtractors do not claim that Workspace's URLs, its
 * Guardrails do not check its Bookmarks, its listeners do not receive its
 * events, its BookmarkSources and Transcriber are not offered to it.
 */
interface Plugin
{
    /**
     * A stable identifier, unique among installed Plugins: lower-case letters,
     * digits and dashes (e.g. "export-markdown"). Per-Workspace settings are
     * kept under it, so never change it.
     */
    public function id(): string;

    /**
     * The name Owners see on the Plugins settings page.
     */
    public function name(): string;

    /**
     * One or two sentences telling Owners what the Plugin does.
     */
    public function description(): string;

    /**
     * The settings an Owner fills in for each Workspace, in display order.
     * Read the values through PluginSettings.
     *
     * @return list<Setting>
     */
    public function settings(): array;

    /**
     * The implementations the Plugin adds.
     */
    public function extensions(): Extensions;
}
