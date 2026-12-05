<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SourceConflict extends Model
{
    use HasFactory;

    public const STATUS_UNRESOLVED = 'unresolved';
    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'business_id',
        'fact_key',
        'fact_label',
        'candidate_facts',
        'resolution_status',
        'resolved_fact_id',
        'resolved_value',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'candidate_facts' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function resolvedFact(): BelongsTo
    {
        return $this->belongsTo(ExtractedFact::class, 'resolved_fact_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}

