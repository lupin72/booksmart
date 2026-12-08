<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookmarking context: Pending Bookmarks waiting in line for a free
 * Processing slot of their Workspace
 * (booksmart.processing.concurrency_per_workspace).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processing_line', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('waiting_since', 6);

            $table->index(['workspace_id', 'waiting_since']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_line');
    }
};
