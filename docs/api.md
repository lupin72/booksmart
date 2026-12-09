# Booksmart API (v1)

The API lets scripts and clients (such as the browser extension) Capture
URLs, read Bookmarks and edit their tags. Base URL: `https://<your-booksmart>/api/v1`.

Requests and responses are JSON (`Content-Type: application/json`). Field
names in responses are camelCase; field names in requests are snake_case.

## Authentication: API Tokens

Every request needs an **API Token** sent as a Bearer token:

```
Authorization: Bearer 12|kBv0...
```

A Member creates API Tokens under **Settings › API Tokens**, choosing a name
and its abilities. The token's value is shown once, right after it is
created; afterwards only its name, abilities and last use are listed. A
Member can revoke a token there at any time; it stops working at once.

A token acts in **the Workspace it was created in** (the Member's current
Workspace at that moment), even if the Member later switches Workspace in the
app. If the Member leaves or is removed from that Workspace, the token is
refused with `403 forbidden`. Nothing outside that Workspace is ever visible
through the token: another Workspace's Bookmarks answer `404 not_found`.

### Abilities

| Ability             | Allows                                                           |
| ------------------- | ---------------------------------------------------------------- |
| `bookmarks:capture` | `POST /bookmarks`                                                |
| `bookmarks:read`    | `GET /bookmarks`, `GET /bookmarks/{id}`                          |
| `bookmarks:tag`     | `POST /bookmarks/{id}/tags`, `DELETE /bookmarks/{id}/tags/{tag}` |
| `bookmarks:delete`  | `DELETE /bookmarks/{id}`                                         |
| `search`            | `GET /search`                                                    |

A request whose token lacks the ability answers `403 missing_ability`.
`GET /token` needs no ability.

Requests are limited to 120 per minute per token's Member (`429 rate_limited`).

## Errors

Every error has the same shape:

```json
{
    "error": {
        "code": "validation_failed",
        "message": "The url field is required.",
        "fields": { "url": ["The url field is required."] }
    }
}
```

`fields` is present only for `validation_failed`.

| Status | `code`               | When                                                                         |
| ------ | -------------------- | ---------------------------------------------------------------------------- |
| 401    | `unauthenticated`    | no token, unknown or revoked token                                           |
| 403    | `missing_ability`    | the token lacks the endpoint's ability                                       |
| 403    | `forbidden`          | the token's Member is no longer in its Workspace                             |
| 404    | `not_found`          | unknown endpoint, or a Bookmark that does not exist in the token's Workspace |
| 405    | `method_not_allowed` | wrong HTTP method                                                            |
| 413    | `too_large`          | Provided Content over the installation's size limit                          |
| 422    | `validation_failed`  | invalid input; see `fields`                                                  |
| 429    | `rate_limited`       | too many requests                                                            |
| 500    | `server_error`       | unexpected failure                                                           |

## Endpoints

### `GET /token`

What the presented token is, so a client can show where it is connected.

```json
{
    "data": {
        "name": "Booksmart for Chrome",
        "abilities": ["bookmarks:capture"],
        "workspace": { "id": "9d0c...", "name": "Ada's Workspace" },
        "member": { "name": "Ada" }
    }
}
```

### `POST /bookmarks` (Capture) — `bookmarks:capture`

| Field              | Type   |                                                       |
| ------------------ | ------ | ----------------------------------------------------- |
| `url`              | string | required; `http` or `https`, at most 2048 characters  |
| `provided_content` | string | optional; the rendered page's HTML (Provided Content) |

Captures the URL into the Workspace and returns immediately; Processing
(Extraction, Enrichment) runs in the background, exactly as when Capturing
from the app. If the Workspace already has a Bookmark with the same Canonical
URL, that Bookmark is returned with `200` and `alreadyCaptured: true` (and is
left unchanged); a new Bookmark answers `201` with `alreadyCaptured: false`.
The response body is the Bookmark detail (below) plus `alreadyCaptured`.

**Provided Content.** For pages Booksmart cannot fetch itself (rendered by
JavaScript, or behind a login the Member has), a client may send the page's
HTML in `provided_content`. Booksmart then never fetches the URL (not even to
follow redirects); the URL is kept as sent. The HTML is held to the same
limits as a fetched page: larger than the installation's fetch limit
(`BOOKSMART_FETCH_MAX_BYTES`, 10 MB by default, counted in UTF-8 bytes) it is
refused with `413 too_large` and nothing is captured. It is never stored or
shown as HTML: Extraction reduces it to readable text and metadata with the
same reader used for fetched pages (scripts, styles, navigation and
boilerplate are dropped), and a page with no readable text Fails Extraction
like a fetched one would. Provided Content is kept with the Bookmark, so
Retry and Reprocess read it again rather than fetching. Addresses claimed by
a more specific extractor (video and audio hosts, `.pdf` files, Plugin sites)
are still handled by that extractor.

### `GET /bookmarks` — `bookmarks:read`

The Workspace's Bookmarks, newest first. Query: `page` (default 1),
`per_page` (1–100, default 25).

```json
{
    "data": [
        {
            "id": "…",
            "url": "…",
            "title": "…",
            "contentType": "article",
            "imageUrl": null,
            "processing": {
                "state": "ready",
                "failedStep": null,
                "failureReason": null
            },
            "tags": ["rivers"],
            "capturedAt": "2026-12-09T10:00:00+00:00"
        }
    ],
    "meta": { "page": 1, "perPage": 25, "total": 1, "lastPage": 1 }
}
```

`processing.state` is one of `pending`, `extracting`, `enriching`, `ready`,
`failed` (then `failedStep` and `failureReason` say where and why).

### `GET /bookmarks/{id}` — `bookmarks:read`

One Bookmark with its metadata, Content and Digest (`null` until they exist):

```json
{
    "data": {
        "id": "…",
        "url": "…",
        "title": "…",
        "contentType": "article",
        "author": "…",
        "publishedAt": "2026-03-14",
        "language": "en",
        "imageUrl": "…",
        "processing": {
            "state": "ready",
            "failedStep": null,
            "failureReason": null
        },
        "tags": ["rivers", "travel"],
        "userTags": ["rivers"],
        "capturedAt": "…",
        "content": "Full readable text…",
        "digest": {
            "summary": "…",
            "keyPoints": ["…"],
            "suggestedTags": ["…"],
            "contentType": "article",
            "estimatedMinutes": 4,
            "language": "en",
            "templateVersion": 1,
            "customFields": [],
            "currentTemplateVersion": 1,
            "outOfDate": false
        }
    }
}
```

### `POST /bookmarks/{id}/tags` — `bookmarks:tag`

Body: `{ "tag": "rivers" }` (at most 64 characters). Adds the tag, or confirms
a Suggested Tag, as a User Tag (Reprocess never removes User Tags).

### `DELETE /bookmarks/{id}/tags/{tag}` — `bookmarks:tag`

Removes the tag (URL-encode it); Enrichment will not suggest it again.

Both tag endpoints answer with the Bookmark's tags afterwards:
`{ "data": { "id": "…", "tags": ["rivers"], "userTags": ["rivers"] } }`.

### `DELETE /bookmarks/{id}` — `bookmarks:delete`

Deletes the Bookmark for good, with its Content, Digest, tags, Note and
stored files. Answers `204 No Content`; `404 not_found` when it does not
exist (or is not in the token's Workspace).

### `GET /search?q=...` — `search`

Hybrid Search (by meaning and by exact words) in the Workspace. `q` is
required (at most 500 characters). The Bookmark list's filters narrow the
results: `tag`, `type` (a Content Type, e.g. `article`, `video`),
`favourite=1`, `read` (`read` or `unread`) and `state` (a Processing state,
e.g. `ready`); unknown values are ignored. Results are best first, each with the
Chunk of its Content that matched best (`null` when only the title or
summary matched):

```json
{
    "query": "how can my site load faster",
    "data": [
        {
            "bookmarkId": "…",
            "url": "…",
            "title": "The case for a slower web",
            "summary": "…",
            "chunk": "A heavier page means a longer load time…"
        }
    ]
}
```

## Connecting a browser extension

A browser extension gets a Capture-only API Token without the Member
copy-pasting anything:

1. The extension opens (e.g. with `chrome.identity.launchWebAuthFlow` or
   `browser.identity.launchWebAuthFlow`):

    ```
    https://<your-booksmart>/connect-extension?client=Booksmart%20for%20Chrome&redirect_uri=https%3A%2F%2F<extension-id>.chromiumapp.org%2Fconnected&state=<random>
    ```

    - `client`: the name shown to the Member and given to the token (≤ 100 characters).
    - `redirect_uri`: the extension's identity redirect address. It must be
      `https`, without credentials or fragment, on a host allowed by the
      installation (`BOOKSMART_CONNECT_REDIRECT_HOSTS`, default
      `*.chromiumapp.org,*.extensions.allizom.org`). Anything else answers
      `400` and no token is ever issued.
    - `state`: an unguessable value the extension checks when it gets the answer (≤ 512 characters).

2. The Member signs in if needed and sees which client asks for what access,
   in which Workspace, and where the token will be sent.

3. On **Approve**, Booksmart creates an API Token named after the client, with
   only `bookmarks:capture`, in the Member's current Workspace, and sends the
   browser to `redirect_uri#token=<token>&state=<state>`. On **Decline**, to
   `redirect_uri#error=access_denied&state=<state>`. The token travels in the
   fragment, so it never reaches a server log.

4. The extension keeps the token and its configurable server URL, and calls
   `GET /api/v1/token` to show where it is connected. The Member sees the
   token under **Settings › API Tokens** and can revoke it there.
