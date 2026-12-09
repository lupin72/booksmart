<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identity/Tenancy context: Workspace exports an Owner asked for. The archive
 * is built in the background, kept on booksmart.exports.disk and downloaded
 * through a time-limited link; expired archives are pruned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->timestampTz('created_at');
            $table->timestampTz('completed_at')->nullable();

            $table->index('workspace_id');
            $table->index('completed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_exports');
    }
};
