<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ingestion context: what is known about the recording behind a video or
 * audio Bookmark, and the Transcript of each audio chunk while the recording
 * is being transcribed (ADR-0012).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_recordings', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->text('title');
            $table->text('channel')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->date('published_on')->nullable();
            $table->string('language', 3)->nullable();
            $table->timestampsTz();
        });

        Schema::create('audio_chunks', function (Blueprint $table) {
            $table->foreignUuid('bookmark_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('transcript')->nullable();
            $table->timestampsTz();

            $table->primary(['bookmark_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audio_chunks');
        Schema::dropIfExists('media_recordings');
    }
};
