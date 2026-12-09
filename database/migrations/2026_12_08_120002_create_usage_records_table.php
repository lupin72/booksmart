<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enrichment context: Usage, one record per AI call made during Processing
 * (Enrichment, embeddings, transcription), with the tokens the provider reported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_records', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            // No foreign key: the tokens were consumed even if the Bookmark is deleted later.
            $table->uuid('bookmark_id')->nullable();
            $table->string('step');
            $table->string('provider');
            $table->string('model')->nullable();
            $table->unsignedBigInteger('input_tokens');
            $table->unsignedBigInteger('output_tokens');
            $table->timestampTz('recorded_at');

            $table->index(['workspace_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_records');
    }
};
