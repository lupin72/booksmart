<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ingestion context: Provided Content sent by a client at Capture time (the
 * rendered page), kept so Extraction and every Reprocess read it instead of
 * fetching the URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provided_contents', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->text('html');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provided_contents');
    }
};
