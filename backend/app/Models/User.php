<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'preferred_locale',
        'must_change_password',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    // Email hamesha choti letters mein save ho taake capital wala duplicate na bane.
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value === null ? null : Str::lower(trim($value)),
        );
    }

    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** Patient ki apni appointment requests. */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'patient_id');
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $notification = new ResetPasswordNotification($token);

        // Local par MAIL_MAILER=log ho to email Gmail par nahi jati, sirf
        // log file mein jati hai. Wahan reset link saaf likh dein taake
        // localhost test ho sakay. Production mein token log/response
        // mein kabhi nahi diya jata.
        if (config('mail.default') === 'log' && app()->environment(['local', 'testing'])) {
            Log::info('Password reset link (sirf local log driver): '.$notification->resetUrl($this));
        }

        $this->notify($notification);
    }
}
