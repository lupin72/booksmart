<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookmarking context: a Member's favourite and read marks and Note.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookmarks', function (Blueprint $table) {
            $table->boolean('is_favourite')->default(false);
            $table->boolean('is_read')->default(false);
            $table->text('note')->nullable();

            $table->index(['workspace_id', 'is_favourite']);
            $table->index(['workspace_id', 'is_read']);
        });
    }

    public function down(): void
    {
        Schema::table('bookmarks', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'is_favourite']);
            $table->dropIndex(['workspace_id', 'is_read']);
            $table->dropColumn(['is_favourite', 'is_read', 'note']);
        });
    }
};
