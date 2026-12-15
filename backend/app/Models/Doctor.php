<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Doctor extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id', 'name', 'name_ur', 'slug', 'specialization_id', 'qualifications',
        'pmdc_number', 'pmdc_verified', 'experience_years', 'clinic_name', 'address',
        'city_id', 'province_id', 'fee', 'about', 'about_ur',
        'consultation_in_clinic', 'consultation_online', 'profile_image',
        'clinic_image', 'clinic_video', 'status', 'rejection_reason',
        'approved_at', 'approved_by', 'subscription_started_at',
        'subscription_ends_at', 'grace_ends_at', 'subscription_status',
        'rating_avg', 'rating_count', 'search_text',
    ];

    protected function casts(): array
    {
        return [
            'pmdc_verified' => 'boolean',
            'consultation_in_clinic' => 'boolean',
            'consultation_online' => 'boolean',
            'approved_at' => 'datetime',
            'subscription_started_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'rating_avg' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function specialization(): BelongsTo
    {
        return $this->belongsTo(Specialization::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(DoctorAvailability::class);
    }

    public function registrationPayments(): HasMany
    {
        return $this->hasMany(RegistrationPayment::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DoctorMessage::class);
    }

    /**
     * Patients ko sirf approved doctor nazar aaye jis ki subscription
     * active hai ya grace period chal raha hai. Dates bhi check hoti hain
     * taake scheduler chalne se pehle bhi expired doctor nazar na aaye.
     * Pending, rejected, suspended aur expired/locked kabhi public nahi.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where($query->qualifyColumn('status'), 'approved')
            ->whereIn($query->qualifyColumn('subscription_status'), ['active', 'expiring_soon', 'grace_period', 'pending_renewal'])
            ->whereNotNull($query->qualifyColumn('subscription_ends_at'))
            ->where(function (Builder $q) use ($now) {
                $q->where($q->qualifyColumn('subscription_ends_at'), '>', $now)
                    ->orWhere($q->qualifyColumn('grace_ends_at'), '>', $now);
            });
    }

    public function isPubliclyVisible(): bool
    {
        return static::query()->publiclyVisible()->whereKey($this->getKey())->exists();
    }

    /** Subscription lock: grace khatam honay ke baad dashboard band. */
    public function isLocked(): bool
    {
        return $this->status === 'expired' || $this->subscription_status === 'locked';
    }

    public function recalculateRating(): void
    {
        $visible = $this->reviews()->where('is_hidden', false);
        $this->update([
            'rating_count' => (clone $visible)->count(),
            'rating_avg' => round((float) ((clone $visible)->avg('rating') ?? 0), 2),
        ]);
    }
}
