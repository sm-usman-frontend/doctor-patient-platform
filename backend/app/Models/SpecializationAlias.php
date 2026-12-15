<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SpecializationAlias extends Model
{
    protected $fillable = ['specialization_id', 'alias', 'normalized_alias', 'language'];
    public function specialization(): BelongsTo { return $this->belongsTo(Specialization::class); }
}
