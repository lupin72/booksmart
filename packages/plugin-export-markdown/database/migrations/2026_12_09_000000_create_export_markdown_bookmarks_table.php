<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The export-markdown Plugin's own copy of each Bookmark it exports, built
 * from the public events. The file name is chosen once and kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_markdown_bookmarks', function (Blueprint $table) {
            $table->uuid('bookmark_id')->primary();
            $table->uuid('workspace_id')->index();
            $table->string('file_name');
            $table->boolean('is_ready')->default(true);
            $table->jsonb('bookmark');
            $table->timestamps();

            $table->unique(['workspace_id', 'file_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_markdown_bookmarks');
    }
};
