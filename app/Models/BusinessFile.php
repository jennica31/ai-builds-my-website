<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessFile extends Model
{
    use HasFactory;

    public const EXTRACTION_PENDING = 'pending';
    public const EXTRACTION_COMPLETED = 'completed';
    public const EXTRACTION_PARTIAL = 'partial';
    public const EXTRACTION_SCANNED_OR_EMPTY = 'scanned_or_empty';
    public const EXTRACTION_FAILED = 'failed';
    public const EXTRACTION_UNSUPPORTED = 'unsupported';

    protected $fillable = [
        'business_id',
        'source_id',
        'file_category',
        'original_filename',
        'stored_path',
        'storage_disk',
        'mime_type',
        'file_size',
        'extraction_status',
        'extracted_text',
        'ai_observations',
        'error_message',
        'approved_for_website',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'ai_observations' => 'array',
            'approved_for_website' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(BusinessSource::class, 'source_id');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf'
            || str_ends_with(strtolower($this->original_filename), '.pdf');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}

