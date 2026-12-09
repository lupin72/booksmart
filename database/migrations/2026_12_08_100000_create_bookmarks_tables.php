<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookmarking context: the Bookmark aggregate and its tags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->text('canonical_url');
            $table->string('processing_state');
            $table->string('failed_step')->nullable();
            $table->text('failure_reason')->nullable();
            $table->string('content_type')->nullable();
            $table->text('title')->nullable();
            $table->string('author')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->string('language', 16)->nullable();
            $table->text('image_url')->nullable();
            $table->unsignedInteger('digest_template_version')->nullable();
            $table->timestampsTz();

            $table->unique(['workspace_id', 'canonical_url']);
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('bookmark_tags', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind');
            $table->timestampsTz();

            $table->primary(['bookmark_id', 'name']);
            $table->index(['workspace_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookmark_tags');
        Schema::dropIfExists('bookmarks');
    }
};
