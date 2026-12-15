<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Specialization extends Model
{
    protected $fillable = ['name_en', 'name_ur', 'name_roman', 'slug'];
    public function aliases(): HasMany { return $this->hasMany(SpecializationAlias::class); }
    public function doctors(): HasMany { return $this->hasMany(Doctor::class); }
}
