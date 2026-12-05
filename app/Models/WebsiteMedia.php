<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteMedia extends Model
{
    use HasFactory;

    public const TARGET_SECTION = 'section';
    public const TARGET_GALLERY = 'gallery';
    public const TARGET_ITEM = 'menu_item';

    public const SOURCE_UPLOADED = 'uploaded';
    public const SOURCE_PDF_EXTRACTED = 'pdf_extracted';
    public const SOURCE_OFFICIAL_WEBSITE = 'official_website';
    public const SOURCE_STOCK = 'stock';

    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REMOVED = 'removed';

    protected $table = 'website_media';

    protected $fillable = [
        'business_id',
        'website_id',
        'website_section_id',
        'target_type',
        'target_key',
        'source_type',
        'business_file_id',
        'image_url',
        'thumbnail_url',
        'alt_text',
        'description',
        'query_used',
        'provider',
        'license',
        'attribution_text',
        'source_page_url',
        'is_illustrative_stock',
        'retrieval_status',
        'error_message',
        'edit_settings',
        'edited_file_path',
        'edited_mime_type',
    ];

    protected function casts(): array
    {
        return [
            'is_illustrative_stock' => 'boolean',
            'edit_settings' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(WebsiteSection::class, 'website_section_id');
    }

    public function businessFile(): BelongsTo
    {
        return $this->belongsTo(BusinessFile::class, 'business_file_id');
    }
}
