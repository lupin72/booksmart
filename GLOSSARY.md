# Booksmart

Booksmart saves links to articles, videos, PDFs and social posts, then reads, summarises, tags and indexes their content in the background so it can be found again by meaning, not only by title.

## Tenancy & Identity

**Workspace**:
The tenant: the boundary that owns bookmarks, tags, templates, credentials and settings. Nothing is shared across workspaces.
_Avoid_: Tenant, team, account, organization

**Member**:
A user's membership in a Workspace, with a role of either Owner or Member.
_Avoid_: Collaborator, seat

**Owner**:
A Member who may change the Workspace's settings, Templates, Provider Credentials and invitations.
_Avoid_: Admin (reserved for the Instance Admin)

**Instance Admin**:
The first user of a self-hosted installation, who controls registration and invitations for the whole installation.
_Avoid_: Superuser, root

**Invitation**:
An Owner's offer, sent by email, for someone to join a Workspace as Owner or Member; its link works once and expires.
_Avoid_: Invite code, join request

**Provider Credentials**:
The AI provider keys a Workspace brings to pay for its own processing.
_Avoid_: API keys, secrets, tokens

**API Token**:
A Member's personal key for the Booksmart API, acting in one Workspace with the abilities the Member chose; its value is shown once.
_Avoid_: API key, access key, Provider Credentials

## Bookmarking

**Bookmark**:
A saved URL within one Workspace, together with everything learned about it.
_Avoid_: Link, item, save, entry

**Canonical URL**:
The normalised form of a URL used to decide whether two saves are the same Bookmark; unique within a Workspace.
_Avoid_: Clean URL, normalized link

**Capture**:
The act of saving a URL as a Bookmark, from any channel (app, bookmarklet, share target, extension, API, import).
_Avoid_: Add, submit, create

**Provided Content**:
Page content supplied at Capture time by the client (e.g. the browser extension's rendered page), used instead of fetching the URL.
_Avoid_: Snapshot, raw HTML

**Processing**:
The lifecycle that turns a captured Bookmark into a Ready one: Pending, Extracting, Enriching, Indexing, Ready, or Failed at a named step.
_Avoid_: Pipeline, job, indexing

**Reprocess**:
Running Processing again on an existing Bookmark, starting from Extraction.
_Avoid_: Refresh, re-run, retry (that is Retry, below)

**Retry**:
Running again only the step a Failed Bookmark failed at, keeping what earlier steps produced (`bookmarks.retry`, `RetryFailedStep`, `Bookmark::retry()`). Retry and Reprocess both resume Processing (the `BookmarkProcessingResumed` event). The automatic re-attempts of a step job after an unexpected error are not Retry: they happen before the Bookmark is Failed.
_Avoid_: Resume, re-run, Reprocess

**Flagged**:
A mark on a Bookmark meaning a Guardrail found something suspicious; the Bookmark stays usable and the reason is shown.
_Avoid_: Blocked, quarantined

**User Tag**:
A tag a Member set or confirmed by hand; Reprocess never removes or replaces it.
_Avoid_: Manual tag, pinned tag

**Suggested Tag**:
A tag proposed by Enrichment; it may be replaced on Reprocess.
_Avoid_: AI tag, auto tag

**Note**:
A Member's personal free text attached to a Bookmark.
_Avoid_: Comment, annotation

## Ingestion

**Extraction**:
Turning a Bookmark's URL (or Provided Content) into Content and its metadata.
_Avoid_: Scraping, parsing, fetching

**Content**:
The full readable text of a Bookmark, including transcripts.
_Avoid_: Body, text, document

**Content Type**:
What the Bookmark points at: article, video, PDF or post.
_Avoid_: Kind, media type, format

**Transcript**:
The Content of an audio or video Bookmark, produced from its audio.
_Avoid_: Captions, subtitles (those are one possible source of a Transcript)

**Source**:
An origin of many Bookmarks at once, such as a browser export or a Pocket archive.
_Avoid_: Importer, provider

**Import**:
Capturing every Bookmark from a Source in one go.
_Avoid_: Sync, migration

## Enrichment

**Enrichment**:
Producing a Bookmark's Digest from its Content with an AI model.
_Avoid_: Analysis, AI processing

**Digest**:
The result of Enrichment: summary, key points, Suggested Tags, estimated reading or listening time, and any Custom Fields.
_Avoid_: Summary (the summary is one part of the Digest), metadata

**Template**:
A Workspace's instructions for Enrichment of one Content Type; versioned, and each Digest records which version produced it.
_Avoid_: Prompt, preset

**Custom Field**:
An extra Digest field defined in a Template, beyond the fixed ones.
_Avoid_: Extra field, property

**Guardrail**:
A check applied to Content before Enrichment or to a Digest after it, which can mark the Bookmark Flagged.
_Avoid_: Filter, sanitizer, moderation

**Workspace Language**:
The language every Digest in a Workspace is written in, whatever the Content's language.
_Avoid_: Locale, output language

**Usage**:
The record of AI tokens consumed, per Workspace, per Processing step and provider.
_Avoid_: Cost, billing, consumption

## Search

**Chunk**:
A passage of a Bookmark's Content that is searchable on its own.
_Avoid_: Segment, fragment, passage

**Search**:
Finding Bookmarks in a Workspace by combining meaning-based and exact-word matching.
_Avoid_: Query, lookup, find

## Extension

**Plugin**:
A separately installed package that adds Extraction for new sites, a Source, a Transcriber, a Guardrail, or reacts to Bookmark events (e.g. export to Obsidian).
_Avoid_: Add-on, module, integration

**Transcriber**:
What turns audio into a Transcript.
_Avoid_: Speech-to-text engine, STT
