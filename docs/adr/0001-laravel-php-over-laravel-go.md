# Laravel 13 (PHP), not Laravel Go

Laravel Go was considered. We chose Laravel 13 on PHP because what the product depends on already exists there and would have to be rewritten in Go: the Laravel AI SDK (`laravel/ai`), the Claude-subscription driver (`beyondcode/laravel-ai-sdk-claude`), native pgvector support (`vector` columns, `whereVectorSimilarTo`), Laravel Boost, and Composer as the delivery mechanism for Plugins. In Go, Plugins would have to be compiled into the binary or run out of process.

Stack: Laravel 13, Inertia + React + TypeScript, Horizon, Reverb, PostgreSQL + pgvector.
