<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ingestion context: the original file a Bookmark's Content was extracted
 * from (a PDF), kept on a filesystem disk for the Workspace's Members.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookmark_originals', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->string('filename');
            $table->string('media_type');
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('page_count')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookmark_originals');
    }
};
