<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class City extends Model
{
    protected $fillable = ['province_id', 'name_en', 'name_ur', 'district', 'slug'];

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function aliases(): HasMany { return $this->hasMany(CityAlias::class); }
    public function doctors(): HasMany { return $this->hasMany(Doctor::class); }
}
