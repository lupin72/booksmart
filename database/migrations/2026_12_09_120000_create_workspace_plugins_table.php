<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_plugins', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('plugin');
            $table->boolean('enabled')->default(false);
            // The Plugin's settings as encrypted JSON (application key); secret values never go back to the browser.
            $table->text('encrypted_settings')->nullable();
            $table->timestamps();

            $table->primary(['workspace_id', 'plugin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_plugins');
    }
};
