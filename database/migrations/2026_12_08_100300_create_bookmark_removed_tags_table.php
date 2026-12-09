<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookmarking context: tags a Member removed from a Bookmark, so Enrichment
 * does not suggest them again on Reprocess. Kept apart from bookmark_tags,
 * which only holds the tags a Bookmark has.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookmark_removed_tags', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestampsTz();

            $table->primary(['bookmark_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookmark_removed_tags');
    }
};
