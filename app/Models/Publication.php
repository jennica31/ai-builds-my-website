<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Publication extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_id',
        'slug',
        'action',
        'version_number',
        'validation_warnings',
        'acted_by',
        'acted_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'validation_warnings' => 'array',
            'acted_at' => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}

