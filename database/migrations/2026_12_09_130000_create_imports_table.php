<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            // "{plugin id}/{source id}", and the Source's name when the Import started.
            $table->string('source');
            $table->string('source_name');
            $table->string('file_name');
            $table->string('status');
            $table->unsignedInteger('total');
            $table->unsignedInteger('captured')->default(0);
            $table->unsignedInteger('already_saved')->default(0);
            $table->unsignedInteger('invalid')->default(0);
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });

        Schema::table('bookmarks', function (Blueprint $table) {
            // Set on Bookmarks an Import Captured: they wait in the Processing line behind those Captured by hand.
            $table->foreignUuid('import_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookmarks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_id');
        });

        Schema::dropIfExists('imports');
    }
};
