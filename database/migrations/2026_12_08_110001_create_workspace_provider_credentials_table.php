<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_provider_credentials', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            // Encrypted with the application key; never sent to the browser.
            $table->text('encrypted_key');
            $table->timestamps();

            $table->primary(['workspace_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_provider_credentials');
    }
};
