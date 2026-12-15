<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Har smart search ka record: asal query, pehchani gayi maloomat
 * aur results count. Zero-result searches dekh kar Super Admin
 * naye alias add kar sakta hai.
 */
class SearchLog extends Model
{
    protected $fillable = [
        'query', 'normalized_query', 'results_count', 'locale',
        'specialization_id', 'city_id', 'province_id', 'name_query',
        'similar_results',
    ];

    protected function casts(): array
    {
        return [
            'results_count' => 'integer',
            'similar_results' => 'boolean',
        ];
    }

    public function specialization(): BelongsTo
    {
        return $this->belongsTo(Specialization::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }
}
