<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dashboard notification (patient, doctor, admin — koi bhi role).
 * Admin wali purani AdminNotification is se alag hai, woh sirf
 * super admin ke doctor-registration alerts ke liye hai.
 */
class AppNotification extends Model
{
    protected $fillable = [
        'user_id', 'appointment_id', 'type', 'title_en', 'title_ur',
        'body_en', 'body_ur', 'is_read', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
