<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RagDocumentChunk extends Model
{
    protected $table = 'rag_document_chunks';

    protected $fillable = [
        'accountability_id',
        'item_number',
        'attachment_id',
        'source_type',
        'source_title',
        'chunk_index',
        'content',
        'metadata',
        'embedding_json',
        'content_hash',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];
}
