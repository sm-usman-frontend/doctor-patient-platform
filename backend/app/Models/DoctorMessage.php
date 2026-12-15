<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class DoctorMessage extends Model
{
    protected $fillable = ['doctor_id', 'sent_by_admin_id', 'type', 'dedupe_key', 'message_en', 'message_ur', 'is_read', 'read_at', 'dismissed_at'];
    protected function casts(): array { return ['is_read' => 'boolean', 'read_at' => 'datetime', 'dismissed_at' => 'datetime']; }
    public function doctor(): BelongsTo { return $this->belongsTo(Doctor::class); }
    public function admin(): BelongsTo { return $this->belongsTo(User::class, 'sent_by_admin_id'); }
}
