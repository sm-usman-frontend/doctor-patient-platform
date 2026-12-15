<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationPayment extends Model
{
    protected $fillable = [
        'doctor_id', 'type', 'method', 'amount', 'screenshot_path', 'status',
        'verified_by', 'verified_at', 'period_start', 'period_end', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'verified_at' => 'datetime',
            'period_start' => 'date',
            'period_end' => 'date',
        ];
    }

    // Screenshot private hai, us ka path kabhi API response mein na jaye.
    protected $hidden = ['screenshot_path'];

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }
}
