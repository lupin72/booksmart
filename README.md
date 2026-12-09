# Booksmart

Booksmart saves links to articles, videos, PDFs and social posts, then reads, summarises, tags and indexes their content in the background so you can find them again by meaning, not only by title. It is open source and self-hostable.

- Domain language: [GLOSSARY.md](GLOSSARY.md)
- Architecture decisions: [docs/adr/](docs/adr)
- Plugin API: [packages/contracts](packages/contracts) (`booksmart/contracts`, MIT)
- First-party Plugins: [packages/plugin-export-markdown](packages/plugin-export-markdown) (Obsidian export: Owners download the Ready Bookmarks as Markdown notes from Settings → Plugins)
- Public API (API Tokens, Capture with Provided Content, connect-extension flow): [docs/api.md](docs/api.md)

Stack: Laravel 13, Inertia + React + TypeScript, Horizon, PostgreSQL + pgvector, Redis.

## Self-hosting

`cd deploy && cp .env.example .env && docker compose up -d` runs the app, Horizon, the scheduler, Reverb, PostgreSQL + pgvector, Redis and, optionally, Ollama. The image includes the Claude Code CLI, yt-dlp, ffmpeg and pdftotext. [docs/self-hosting.md](docs/self-hosting.md) walks through the first run, configuration, the Claude subscription token, provider choice and upgrades.

## Running locally

You only need Docker. PHP, Composer, Node, PostgreSQL and Redis all run in containers through [Laravel Sail](https://laravel.com/docs/sail); do not install or run them on the host.

```bash
git clone git@github.com:lupin72/booksmart.git && cd booksmart

# 1. Install PHP dependencies with a throwaway Composer container (vendor/ provides Sail itself)
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
    laravelsail/php84-composer:latest composer install --ignore-platform-reqs

# 2. Configure the environment
cp .env.example .env

# 3. Start the containers (app, Reverb, PostgreSQL + pgvector, Redis, Mailpit)
./vendor/bin/sail up -d

# 4. Generate the key, migrate and build the frontend
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

The app container is built from `docker/8.4/Dockerfile` (Sail's PHP 8.4 runtime plus the tools Extraction runs, such as `pdftotext` from poppler-utils); after pulling a change to it, run `./vendor/bin/sail build --no-cache`.

The app is now at <http://localhost> (or `http://localhost:$APP_PORT`). Mail sent by the app is caught by Mailpit at <http://localhost:8025>.

Live Processing progress comes from the `reverb` service (Laravel Reverb) on `FORWARD_REVERB_PORT`; set `BROADCAST_CONNECTION=null` to turn it off, and pages poll instead.

Useful commands (add `alias sail='./vendor/bin/sail'` to your shell):

| Task                            | Command                                                   |
| ------------------------------- | --------------------------------------------------------- |
| Vite dev server with hot reload | `sail npm run dev`                                        |
| Queue worker (Horizon)          | `sail artisan horizon`                                    |
| Artisan / Composer / npm        | `sail artisan …`, `sail composer …`, `sail npm …`         |
| Stop the containers             | `sail stop` (or `sail down -v` to also drop the database) |

### Running several checkouts side by side

The Compose project name and every forwarded port come from `.env`, so several clones or git worktrees can run at the same time. Give each one its own values:

```dotenv
COMPOSE_PROJECT_NAME=booksmart_feature_x
APP_PORT=10030
VITE_PORT=10031
FORWARD_DB_PORT=10032
FORWARD_REDIS_PORT=10033
FORWARD_MAILPIT_PORT=10034
FORWARD_MAILPIT_DASHBOARD_PORT=10035
FORWARD_REVERB_PORT=10036
```

## Tests and quality checks

Tests use [Pest 4](https://pestphp.com) and run against the real PostgreSQL + pgvector `testing` database that Sail creates (never SQLite). Browser tests (`tests/Browser`) use the Pest browser plugin with Playwright; install Chromium once per container and build the assets first:

```bash
./vendor/bin/sail npx playwright install chromium   # once
./vendor/bin/sail npm run build                     # browser tests use the built assets (stop `npm run dev` so public/hot does not exist)
```

Then:

```bash
./vendor/bin/sail test                                       # unit, feature and browser tests
./vendor/bin/sail test tests/Browser                         # browser tests only
./vendor/bin/sail bin pint --test                            # code style
./vendor/bin/sail bin phpstan analyse --memory-limit=1G      # Larastan, level max
./vendor/bin/sail npm run check                              # frontend lint and format
./vendor/bin/sail npm run types:check                        # TypeScript
```

GitHub Actions runs the same checks on every push and pull request (`.github/workflows/tests.yml`).

## Licence

The Booksmart core is licensed under the [GNU Affero General Public License v3.0](LICENSE). The `booksmart/contracts` package is MIT licensed so Plugins may use any licence (see ADR-0007).
