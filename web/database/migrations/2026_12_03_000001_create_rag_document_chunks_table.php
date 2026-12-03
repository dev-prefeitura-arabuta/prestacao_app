<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        }

        if (! Schema::hasTable('rag_document_chunks')) {
            Schema::create('rag_document_chunks', function (Blueprint $table) use ($driver) {
                $table->id();
                $table->unsignedInteger('accountability_id')->nullable()->index();
                $table->unsignedInteger('item_number')->nullable()->index();
                $table->unsignedInteger('attachment_id')->nullable()->index();
                $table->string('source_type', 40)->default('attachment')->index(); // attachment, database, legislation
                $table->string('source_title', 255);
                $table->unsignedInteger('chunk_index')->default(0);
                $table->text('content');
                if ($driver === 'pgsql') {
                    $table->jsonb('metadata')->nullable();
                } else {
                    $table->json('metadata')->nullable();
                }
                $table->text('embedding_json')->nullable();
                $table->char('content_hash', 64)->index();
                $table->timestamps();
            });

            if ($driver === 'pgsql') {
                // Coluna vetorial nativa pgvector (384 dimensões) + índice HNSW para busca por cosseno
                DB::statement('ALTER TABLE rag_document_chunks ADD COLUMN embedding vector(384)');
                DB::statement('CREATE INDEX rag_document_chunks_embedding_hnsw_idx ON rag_document_chunks USING hnsw (embedding vector_cosine_ops)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rag_document_chunks');
    }
};
