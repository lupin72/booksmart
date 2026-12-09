<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enrichment context: every version of each Workspace Template, the Workspace
 * Language, and on each Digest the Template it came from and its Custom Fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('content_type');
            $table->unsignedInteger('version');
            $table->text('instructions');
            $table->jsonb('custom_fields');
            $table->timestampsTz();

            $table->primary(['workspace_id', 'content_type', 'version']);
        });

        Schema::create('workspace_languages', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('language', 16);
            $table->timestampsTz();
        });

        Schema::table('digests', function (Blueprint $table) {
            $table->string('template_content_type')->nullable();
            $table->jsonb('custom_fields')->default('[]');
        });

        DB::table('digests')->update(['template_content_type' => DB::raw('content_type')]);
    }

    public function down(): void
    {
        Schema::table('digests', function (Blueprint $table) {
            $table->dropColumn(['template_content_type', 'custom_fields']);
        });

        Schema::dropIfExists('workspace_languages');
        Schema::dropIfExists('templates');
    }
};
