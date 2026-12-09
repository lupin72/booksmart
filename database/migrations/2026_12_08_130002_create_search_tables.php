<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Search context (ADR-0004, ADR-0008): each indexed Bookmark's searchable
 * document (title and summary full-text vector, summary embedding) and its
 * Chunks (text, full-text vector, embedding). Every vector records the model
 * that produced it. The vector size is the installation's embedding
 * dimension (booksmart.search.embeddings.dimensions).
 */
return new class extends Migration
{
    public function up(): void
    {
        $dimensions = config()->integer('booksmart.search.embeddings.dimensions');

        Schema::create('search_documents', function (Blueprint $table) use ($dimensions) {
            $table->foreignUuid('bookmark_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->text('title')->nullable();
            $table->text('summary')->nullable();
            $table->tsvector('search_vector')->storedAs(
                "setweight(to_tsvector('simple', coalesce(title, '')), 'A') || setweight(to_tsvector('simple', coalesce(summary, '')), 'B')"
            );
            $table->vector('summary_embedding', $dimensions)->nullable();
            $table->string('summary_embedding_model')->nullable();
            $table->timestampsTz();

            $table->index('workspace_id');
            $table->index('summary_embedding_model');
        });

        Schema::create('chunks', function (Blueprint $table) use ($dimensions) {
            $table->uuid('id')->primary();
            $table->foreignUuid('bookmark_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('text');
            $table->tsvector('search_vector')->storedAs("to_tsvector('simple', text)");
            $table->vector('embedding', $dimensions)->nullable();
            $table->string('embedding_model')->nullable();
            $table->timestampsTz();

            $table->unique(['bookmark_id', 'position']);
            $table->index('workspace_id');
            $table->index('embedding_model');
        });

        DB::statement('CREATE INDEX search_documents_search_vector_gin ON search_documents USING gin (search_vector)');
        DB::statement('CREATE INDEX search_documents_summary_embedding_hnsw ON search_documents USING hnsw (summary_embedding vector_cosine_ops)');
        DB::statement('CREATE INDEX chunks_search_vector_gin ON chunks USING gin (search_vector)');
        DB::statement('CREATE INDEX chunks_embedding_hnsw ON chunks USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
        Schema::dropIfExists('search_documents');
    }
};
