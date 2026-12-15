<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Province extends Model
{
    protected $fillable = ['name_en', 'name_ur', 'slug'];

    public function cities(): HasMany
    {
        return $this->hasMany(City::class);
    }
}
