<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteSection extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_id',
        'section_key',
        'section_type',
        'heading',
        'sort_order',
        'is_visible',
        'content_json',
        'pending_regeneration_json',
        'pending_instruction',
        'last_regenerated_at',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
            'content_json' => 'array',
            'pending_regeneration_json' => 'array',
            'last_regenerated_at' => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}

