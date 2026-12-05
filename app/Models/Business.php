<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Business extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'city',
        'category',
        'description',
        'address',
        'phone',
        'email',
        'website_url',
        'instagram_url',
        'facebook_url',
        'linkedin_url',
        'other_social_links',
        'google_business_url',
        'onboarding_step',
    ];

    protected function casts(): array
    {
        return [
            'other_social_links' => 'array',
            'onboarding_step' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(BusinessSource::class)->latest('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(BusinessFile::class)->latest('id');
    }

    public function facts(): HasMany
    {
        return $this->hasMany(ExtractedFact::class)->orderBy('fact_key')->orderByDesc('id');
    }

    public function conflicts(): HasMany
    {
        return $this->hasMany(SourceConflict::class)->latest('id');
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class)->latest('updated_at');
    }

    public function media(): HasMany
    {
        return $this->hasMany(WebsiteMedia::class)->orderBy('id');
    }

    public function latestWebsite(): HasOne
    {
        return $this->hasOne(Website::class)->latestOfMany();
    }
}

