<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A null "enabled" means no Owner turned the Plugin on or off, so the
     * Workspace follows booksmart.plugins.enabled_by_default (saving
     * settings alone does not turn a default-on Plugin off).
     */
    public function up(): void
    {
        Schema::table('workspace_plugins', function (Blueprint $table) {
            $table->boolean('enabled')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_plugins', function (Blueprint $table) {
            $table->boolean('enabled')->nullable(false)->default(false)->change();
        });
    }
};
