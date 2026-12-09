# Self-hosting Booksmart

Booksmart ships as one Docker image and a Docker Compose file. This guide takes you from an empty machine to your first Ready Bookmark, then covers configuration, AI providers and upgrades.

## What runs

`deploy/compose.yaml` starts these services:

| Service     | What it does                                                                                     |
| ----------- | ------------------------------------------------------------------------------------------------ |
| `app`       | The web app (FrankenPHP) on port `APP_PORT` (8000). Runs the database migrations when it starts. |
| `horizon`   | Queue workers: the Processing steps, and the downloads and transcriptions of video and audio.    |
| `scheduler` | Runs scheduled tasks.                                                                            |
| `reverb`    | WebSocket server for live Processing progress, on port `REVERB_PORT` (8080).                     |
| `pgsql`     | PostgreSQL 18 with pgvector.                                                                     |
| `redis`     | Queues and cache.                                                                                |
| `ollama`    | Optional (Compose profile `ollama`): local embeddings for Search.                                |

`app`, `horizon`, `scheduler` and `reverb` run the same image (`ghcr.io/lupin72/booksmart`), which contains the tools the queue workers call: the Claude Code CLI (`claude`), `yt-dlp`, `ffmpeg` and `pdftotext`. They share one `storage` volume, so every worker sees the same media directory while a recording is transcribed.

Data lives in the Docker volumes `storage` (files, PDFs, the generated app key), `pgsql` and `redis`, prefixed with the project name (`booksmart_` by default).

## First run

You need Docker with Compose v2.24 or later, about 2 GB of free RAM (4 GB with Ollama) and an AI provider: a Claude subscription or an API key (see [Choosing AI providers](#choosing-ai-providers)).

1. Get the Compose files:

    ```bash
    git clone https://github.com/lupin72/booksmart.git
    cd booksmart/deploy
    cp .env.example .env
    ```

2. Edit `.env`. For a first try set at least:
    - `DB_PASSWORD`: any long random string.
    - `APP_URL`: the address you will open, e.g. `http://localhost:8000`.
    - Your Enrichment provider: either `CLAUDE_CODE_OAUTH_TOKEN` (see [Claude subscription token](#claude-subscription-token)) or `BOOKSMART_ENRICHMENT_PROVIDER=anthropic` and `ANTHROPIC_API_KEY`.

3. Start everything:

    ```bash
    docker compose up -d
    ```

    Compose pulls the image (or builds it from the repository if it cannot be pulled), starts PostgreSQL and Redis, then the app, which runs the migrations. `docker compose ps` shows every service `running`, and `app` `healthy` once it answers.

4. Save the app key. On the first start the app generates `APP_KEY` and prints it:

    ```bash
    docker compose logs app | grep APP_KEY=
    ```

    Paste that line into `.env`. The key encrypts Provider Credentials and sessions: keep a copy with your backups. (It is also stored in the `storage` volume, so the services keep working until you do.) Run `docker compose up -d` again after editing `.env`.

5. Create your account. Open `APP_URL` and register. The first account becomes the **Instance Admin**, with a personal Workspace; registration then closes and further people join by invitation.

    Booksmart asks you to verify your email address. With the default `MAIL_MAILER=log` no mail is sent: the message is written to the log instead (`docker compose logs app`, look for `/email/verify/`). Without mail set up, you can also mark your own address verified:

    ```bash
    docker compose exec app php artisan tinker --execute 'App\Models\User::where("email", "you@example.com")->first()->markEmailAsVerified();'
    ```

    Configure SMTP (see [Mail](#mail)) so invitations reach people.

6. Save your first Bookmark. On **Bookmarks**, paste the address of an article and save it. It goes from Pending through Extracting and Enriching to **Ready** within a minute or so, with a Digest: summary, key points and Suggested Tags. If it Fails, the reason is shown on the Bookmark; `docker compose logs horizon` has the details.

## Configuration

All settings are environment variables in `deploy/.env`; `deploy/.env.example` lists the common ones with their defaults. Apply changes with `docker compose up -d` (Compose recreates the containers whose settings changed).

| Variable                                               | Default                         | Meaning                                                                                     |
| ------------------------------------------------------ | ------------------------------- | ------------------------------------------------------------------------------------------- |
| `BOOKSMART_VERSION`                                    | `latest`                        | Image tag. `latest` follows `main`; pin a version (e.g. `1.2.0`) for controlled upgrades.   |
| `APP_KEY`                                              | generated on first start        | Encryption key. Never change it once set, or stored Provider Credentials become unreadable. |
| `APP_URL`, `APP_PORT`                                  | `http://localhost:8000`, `8000` | Public address and the host port of the web app.                                            |
| `TRUSTED_PROXIES`                                      | (none)                          | Proxies whose `X-Forwarded-*` headers are trusted: `*` or a list of addresses.              |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`            | `booksmart`                     | PostgreSQL database and credentials, set when the `pgsql` volume is first created.          |
| `MAIL_*`                                               | `MAIL_MAILER=log`               | Outgoing mail (invitations, verification, Instance Admin notices).                          |
| `BOOKSMART_ENRICHMENT_*`, `CLAUDE_CODE_*`              | see below                       | Who writes the Digests.                                                                     |
| `BOOKSMART_TRANSCRIPTION_PROVIDER`                     | `openai`                        | Who transcribes video and audio (`openai` or `groq`).                                       |
| `AI_DEFAULT_FOR_EMBEDDINGS`                            | `openai`                        | Who computes the embeddings for Search (`openai` or `ollama`).                              |
| `BOOKSMART_MEDIA_MAX_DURATION_SECONDS`                 | `10800` (3 h)                   | Longest recording Booksmart transcribes.                                                    |
| `HORIZON_MAX_PROCESSES`, `HORIZON_MEDIA_MAX_PROCESSES` | `10`, `4`                       | Parallel Processing steps, and parallel downloads and transcriptions.                       |
| `BOOKSMART_EMBEDDINGS_DIMENSIONS`                      | `768`                           | Vector size of the embedding model; fits `nomic-embed-text` and `text-embedding-3-small`.   |
| `COMPOSE_PROFILES`                                     | (none)                          | `ollama` starts the Ollama service with the others.                                         |

The image always runs as the self-hosted edition (`BOOKSMART_EDITION=self-hosted`).

### HTTPS and reverse proxies

The app serves plain HTTP on `APP_PORT`. To put it on the internet, run it behind a reverse proxy that terminates HTTPS (Caddy, Traefik, nginx), set `APP_URL=https://booksmart.example.com` and `TRUSTED_PROXIES` to the proxy's address (or `*` when only the proxy can reach the app). Proxy WebSocket traffic for live progress to `REVERB_PORT` and tell browsers where to connect with `REVERB_BROWSER_HOST`, `REVERB_BROWSER_PORT=443` and `REVERB_BROWSER_SCHEME=https` (no image rebuild needed: pages receive these at runtime). A minimal Caddyfile:

```caddyfile
booksmart.example.com {
    reverse_proxy localhost:8000
}
```

### Mail

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=booksmart@example.com
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=booksmart@example.com
```

## Choosing AI providers

Booksmart uses AI for three things, each configured on its own:

| Task                         | Providers                                                       | Setting                            |
| ---------------------------- | --------------------------------------------------------------- | ---------------------------------- |
| Enrichment (Digests)         | Claude subscription (`claude-code`), `anthropic`, `openai`, ... | `BOOKSMART_ENRICHMENT_PROVIDER`    |
| Transcription (video, audio) | `openai`, `groq`                                                | `BOOKSMART_TRANSCRIPTION_PROVIDER` |
| Embeddings (Search)          | `openai`, `ollama`                                              | `AI_DEFAULT_FOR_EMBEDDINGS`        |

Each provider needs its key in `.env`: `ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, `GROQ_API_KEY`. Owners can also save their Workspace's own Provider Credentials (Anthropic, OpenAI) under Settings; a Workspace's own credentials always take precedence over the instance's (ADR-0003).

The embedding model is fixed per installation (ADR-0004): choose it before you save many Bookmarks. The provider is `AI_DEFAULT_FOR_EMBEDDINGS` and the model is that provider's default embeddings model (`text-embedding-3-small` for `openai`, `OLLAMA_EMBEDDING_MODEL` for `ollama`). `BOOKSMART_EMBEDDINGS_DIMENSIONS` (default `768`) must match what the model returns: `nomic-embed-text` gives 768, `text-embedding-3-small` is shortened to it; for another Ollama model set its native size (e.g. 1024 for `mxbai-embed-large`). Set it before the first start: it sizes the vector columns, and changing it later needs a new migration. Changing only the model (same size) means re-embedding every Bookmark: `docker compose exec app php artisan booksmart:reembed`.

### Claude subscription token

A self-hosted Booksmart can write Digests with the Instance Admin's own Claude subscription (Pro or Max) through the Claude Code CLI that is in the image. It is meant for your personal use: Anthropic does not allow serving other people's requests with subscription credentials, so give other Workspaces their own Provider Credentials.

1. On any computer with a browser, install Claude Code (`npm install -g @anthropic-ai/claude-code`, or the installer from <https://claude.com/claude-code>) and run:

    ```bash
    claude setup-token
    ```

    Sign in; it prints a token starting with `sk-ant-oat01-`, valid for one year.

2. In `deploy/.env`:

    ```dotenv
    BOOKSMART_ENRICHMENT_PROVIDER=claude-code
    CLAUDE_CODE_OAUTH_TOKEN=sk-ant-oat01-...
    CLAUDE_CODE_MODEL=sonnet          # or opus, haiku
    # Optional: keep going on an API key when the subscription is rate limited
    BOOKSMART_ENRICHMENT_FALLBACK_PROVIDER=anthropic
    ANTHROPIC_API_KEY=sk-ant-api03-...
    ```

3. `docker compose up -d`. Check the CLI in a worker: `docker compose exec horizon claude --version`.

When the token expires or is revoked, the affected Bookmarks Fail at Enriching and the Instance Admin gets an email (at most hourly). Run `claude setup-token` again, update `.env`, `docker compose up -d`, then Retry the Failed Bookmarks.

### Local embeddings with Ollama

Ollama runs the embedding model on your machine, so Search costs nothing per Bookmark and no Content leaves it.

```dotenv
COMPOSE_PROFILES=ollama
AI_DEFAULT_FOR_EMBEDDINGS=ollama
OLLAMA_EMBEDDING_MODEL=nomic-embed-text
```

`docker compose up -d` then also starts `ollama`, and `ollama-models` downloads the model once into the `ollama` volume and exits. To use an Ollama you already run elsewhere, leave the profile off and set `OLLAMA_URL=http://your-host:11434`.

## Plugins

Plugins are Composer packages; Laravel discovers them when they are installed, with no change to the core. The image contains the first-party Plugins of `packages/`. To add another one, build your own image from a checkout: `composer require vendor/booksmart-plugin`, then `docker compose build` (see below). Installed Plugins appear for Owners under Settings → Plugins, disabled until an Owner enables them for their Workspace, except the first-party `import` and `social` Plugins, which every Workspace starts with (an Owner may disable them; `BOOKSMART_PLUGINS_ENABLED_BY_DEFAULT` lists them); their settings are stored encrypted with `APP_KEY`.

## Upgrades

```bash
cd booksmart/deploy
git pull                    # newer Compose file and .env.example
docker compose pull         # newer image (the tag in BOOKSMART_VERSION)
docker compose up -d        # recreates the containers; the app runs new migrations on start
```

Read the release notes before upgrading across a major version, and back up first. Horizon finishes the job it is running before its container stops (up to two minutes); a longer download or transcription is retried by the new container. To run migrations yourself instead, set `BOOKSMART_MIGRATE=false` and run `docker compose run --rm app php artisan migrate --force`.

To build the image from your checkout instead of pulling it (for example on a fork), run `docker compose build` and set `BOOKSMART_IMAGE` to a local name.

## Backups

Back up the database and the `storage` volume, plus your `deploy/.env` (it holds `APP_KEY`):

```bash
docker compose exec pgsql pg_dump -U booksmart -Fc booksmart > booksmart.dump
docker run --rm -v booksmart_storage:/storage -v "$PWD":/backup alpine tar czf /backup/storage.tgz -C /storage .
```

Restore with `pg_restore --clean -d booksmart` inside the `pgsql` container and by extracting the archive into the volume.

## Day-to-day commands

| Task                        | Command                                                  |
| --------------------------- | -------------------------------------------------------- |
| Status                      | `docker compose ps`                                      |
| Logs of a service           | `docker compose logs -f app` (or `horizon`, `scheduler`) |
| Artisan                     | `docker compose exec app php artisan ...`                |
| Queue status                | `docker compose exec horizon php artisan horizon:status` |
| Failed jobs                 | `docker compose exec app php artisan queue:failed`       |
| Stop / start                | `docker compose stop` / `docker compose up -d`           |
| Remove everything, data too | `docker compose down -v`                                 |
