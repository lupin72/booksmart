<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enrichment context: the Digest of each Bookmark.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digests', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->text('summary');
            $table->jsonb('key_points');
            $table->jsonb('suggested_tags');
            $table->string('content_type');
            $table->unsignedInteger('estimated_minutes');
            $table->string('language', 16);
            $table->unsignedInteger('template_version');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digests');
    }
};
