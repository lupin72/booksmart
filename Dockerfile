# syntax=docker/dockerfile:1

# Booksmart production image (self-hosting). One image runs every role of
# deploy/compose.yaml: the web app (FrankenPHP), Horizon, the scheduler and
# Reverb. See docs/self-hosting.md. The development environment is Sail
# (compose.yaml, docker/8.4), not this file.

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24

FROM node:${NODE_VERSION}-bookworm-slim AS node

# ---------------------------------------------------------------------------
# Runtime: PHP + the tools queue workers shell out to.
# ---------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php${PHP_VERSION}-bookworm AS runtime

ARG CLAUDE_CODE_VERSION=latest
ARG YT_DLP_VERSION=latest

ENV DEBIAN_FRONTEND=noninteractive \
    TZ=UTC \
    LANG=C.UTF-8 \
    SERVER_NAME=:8080 \
    XDG_CONFIG_HOME=/config \
    XDG_DATA_HOME=/data

# ffmpeg splits audio, poppler-utils provides pdftotext/pdfinfo.
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl ffmpeg poppler-utils unzip \
    && rm -rf /var/lib/apt/lists/*

RUN install-php-extensions bcmath gd intl opcache pcntl pdo_pgsql pgsql redis sockets zip

# Node runs the Claude Code CLI and solves YouTube's JavaScript challenges for yt-dlp.
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && npm install --global --no-fund --no-audit "@anthropic-ai/claude-code@${CLAUDE_CODE_VERSION}" \
    && npm cache clean --force \
    && claude --version

# yt-dlp downloads the audio of video and audio Bookmarks (standalone build, bundles Python).
RUN case "$(dpkg --print-architecture)" in \
        amd64) asset=yt-dlp_linux ;; \
        arm64) asset=yt-dlp_linux_aarch64 ;; \
        *) echo "Unsupported architecture for yt-dlp" >&2 && exit 1 ;; \
    esac \
    && if [ "$YT_DLP_VERSION" = "latest" ]; then url="https://github.com/yt-dlp/yt-dlp/releases/latest/download/$asset"; \
       else url="https://github.com/yt-dlp/yt-dlp/releases/download/$YT_DLP_VERSION/$asset"; fi \
    && curl -fsSL "$url" -o /usr/local/bin/yt-dlp \
    && chmod a+rx /usr/local/bin/yt-dlp \
    && yt-dlp --version \
    && ffmpeg -version | head -n 1 \
    && pdftotext -v

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/99-booksmart.ini"

WORKDIR /app

# ---------------------------------------------------------------------------
# Build: Composer dependencies and frontend assets (Wayfinder needs PHP).
# Platform independent, so it runs natively when building other platforms.
# ---------------------------------------------------------------------------
FROM --platform=$BUILDPLATFORM runtime AS build

COPY composer.json composer.lock ./
COPY packages ./packages
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-fund --no-audit

COPY . .
RUN rm -f .env public/hot \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules tests

# ---------------------------------------------------------------------------
# Final image
# ---------------------------------------------------------------------------
FROM runtime AS app

ARG UID=1000
ARG GID=1000

RUN groupadd --gid "$GID" booksmart \
    && useradd --uid "$UID" --gid "$GID" --create-home --shell /bin/bash booksmart \
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p /config/caddy /data/caddy \
    && chown -R booksmart:booksmart /config /data

COPY --from=build --chown=booksmart:booksmart /app /app
COPY --chmod=755 docker/production/entrypoint.sh /usr/local/bin/booksmart-entrypoint

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

USER booksmart

EXPOSE 8080

ENTRYPOINT ["booksmart-entrypoint"]
CMD ["app"]
