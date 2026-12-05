<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessSource extends Model
{
    use HasFactory;

    public const TYPE_MANUAL_FORM = 'manual_form';
    public const TYPE_UPLOADED_PDF = 'uploaded_pdf';
    public const TYPE_UPLOADED_IMAGE = 'uploaded_image';
    public const TYPE_EXISTING_WEBSITE = 'existing_website';
    public const TYPE_SOCIAL_LINK = 'social_link';
    public const TYPE_GOOGLE_BUSINESS = 'google_business';
    public const TYPE_WEB_SEARCH = 'web_search';
    public const TYPE_OWNER_CLARIFICATION = 'owner_clarification';

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_FAILED = 'failed';
    public const STATUS_UNSUPPORTED = 'unsupported';

    protected $fillable = [
        'business_id',
        'source_type',
        'source_url',
        'source_label',
        'retrieval_status',
        'retrieved_content',
        'retrieval_metadata',
        'error_message',
        'retrieved_at',
    ];

    protected function casts(): array
    {
        return [
            'retrieval_metadata' => 'array',
            'retrieved_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(BusinessFile::class, 'source_id');
    }

    public function facts(): HasMany
    {
        return $this->hasMany(ExtractedFact::class, 'source_id');
    }
}

