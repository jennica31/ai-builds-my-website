<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Website extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_UNPUBLISHED = 'unpublished';

    protected $fillable = [
        'business_id',
        'user_id',
        'title',
        'slug',
        'meta_description',
        'category_template',
        'theme_config',
        'status',
        'current_version_number',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'theme_config' => 'array',
            'current_version_number' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(WebsiteSection::class)->orderBy('sort_order');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(WebsiteVersion::class)->orderByDesc('version_number');
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class)->orderByDesc('acted_at');
    }

    public function media(): HasMany
    {
        return $this->hasMany(WebsiteMedia::class)->orderBy('id');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }
}

