<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Search context: a Bookmark's Note is part of its full-text document, so a
 * Member finds a Bookmark by what they wrote about it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE search_documents ADD COLUMN note text NULL');
        $this->searchVector("setweight(to_tsvector('simple', coalesce(title, '')), 'A') || setweight(to_tsvector('simple', coalesce(summary, '')), 'B') || setweight(to_tsvector('simple', coalesce(note, '')), 'B')");
    }

    public function down(): void
    {
        $this->searchVector("setweight(to_tsvector('simple', coalesce(title, '')), 'A') || setweight(to_tsvector('simple', coalesce(summary, '')), 'B')");
        DB::statement('ALTER TABLE search_documents DROP COLUMN note');
    }

    /**
     * A generated column's expression cannot be altered: drop and add it again.
     */
    private function searchVector(string $expression): void
    {
        DB::statement('ALTER TABLE search_documents DROP COLUMN search_vector');
        DB::statement("ALTER TABLE search_documents ADD COLUMN search_vector tsvector GENERATED ALWAYS AS ({$expression}) STORED");
        DB::statement('CREATE INDEX search_documents_search_vector_gin ON search_documents USING gin (search_vector)');
    }
};
