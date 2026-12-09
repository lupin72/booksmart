<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ingestion context: the extracted Content of each Bookmark.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookmark_contents', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookmark_contents');
    }
};
