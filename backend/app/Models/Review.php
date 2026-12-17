<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Review extends Model
{
    protected $fillable = ['doctor_id', 'user_id', 'rating', 'comment', 'is_hidden', 'is_verified'];
    protected function casts(): array { return ['rating' => 'integer', 'is_hidden' => 'boolean', 'is_verified' => 'boolean']; }
    public function doctor(): BelongsTo { return $this->belongsTo(Doctor::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
