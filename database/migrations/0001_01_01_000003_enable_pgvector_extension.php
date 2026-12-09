<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Search stores embeddings in pgvector columns (ADR-0004, ADR-0008).
     */
    public function up(): void
    {
        Schema::ensureVectorExtensionExists();
    }
};
