<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AdminNotification extends Model
{
    protected $fillable = ['doctor_id', 'type', 'dedupe_key', 'title', 'message', 'is_read', 'read_at'];
    protected function casts(): array { return ['is_read' => 'boolean', 'read_at' => 'datetime']; }
    public function doctor(): BelongsTo { return $this->belongsTo(Doctor::class); }
}
