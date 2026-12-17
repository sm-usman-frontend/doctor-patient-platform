<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase A: appointment request system, dashboard notifications,
 * doctor live availability, clinic exact location (Near Me),
 * verified reviews aur support hours setting.
 *
 * Sab changes hasTable/hasColumn guards ke sath hain taake migration
 * dobara chal jaye to bhi koi error na aye. Hacker ke localhost par
 * start-local.bat ka migrate ye khud laga dega.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Doctor ki exact clinic location aur aaj ki live availability.
        $doctorColumns = [
            'latitude' => fn (Blueprint $table) => $table->decimal('latitude', 10, 7)->nullable(),
            'longitude' => fn (Blueprint $table) => $table->decimal('longitude', 10, 7)->nullable(),
            'live_available' => fn (Blueprint $table) => $table->boolean('live_available')->nullable(),
            'live_available_date' => fn (Blueprint $table) => $table->date('live_available_date')->nullable(),
        ];
        foreach ($doctorColumns as $column => $definition) {
            if (! Schema::hasColumn('doctors', $column)) {
                Schema::table('doctors', $definition);
            }
        }

        // Verified review: sirf confirmed appointment wala naya review.
        if (! Schema::hasColumn('reviews', 'is_verified')) {
            Schema::table('reviews', function (Blueprint $table) {
                $table->boolean('is_verified')->default(false)->index();
            });
        }

        if (! Schema::hasTable('appointments')) {
            Schema::create('appointments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
                $table->date('appointment_date');
                $table->time('preferred_time');
                $table->enum('consultation_type', ['in_clinic', 'online']);
                // Patient ka phone sirf doctor (aur admin) ko dikhta hai,
                // public listing/profile mein kabhi nahi jata.
                $table->string('patient_phone', 30);
                $table->text('note')->nullable();
                $table->enum('status', ['pending', 'accepted', 'rejected', 'cancelled', 'completed'])
                    ->default('pending')->index();
                // Reject/cancel ki wajah, dono parties ko dikhti hai.
                $table->text('status_reason')->nullable();
                $table->string('cancelled_by', 20)->nullable(); // patient | doctor
                $table->timestamps();
                $table->index(['patient_id', 'doctor_id', 'appointment_date', 'status'], 'appointments_duplicate_idx');
                $table->index(['doctor_id', 'status', 'appointment_date'], 'appointments_doctor_status_idx');
            });
        }

        if (! Schema::hasTable('app_notifications')) {
            Schema::create('app_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('appointment_id')->nullable()
                    ->constrained()->nullOnDelete();
                $table->string('type')->index();
                $table->string('title_en');
                $table->string('title_ur')->nullable();
                $table->text('body_en');
                $table->text('body_ur')->nullable();
                $table->boolean('is_read')->default(false)->index();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'is_read', 'created_at'], 'app_notifications_user_idx');
            });
        }

        // Support hours default, admin panel se badla ja sakta hai.
        if (Schema::hasTable('settings')) {
            $existing = DB::table('settings')->where('key', 'support_hours')->first();
            if (! $existing) {
                DB::table('settings')->insert([
                    'key' => 'support_hours', 'value' => '9 AM - 9 PM',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif ($existing->value === null || trim((string) $existing->value) === '') {
                DB::table('settings')->where('key', 'support_hours')
                    ->update(['value' => '9 AM - 9 PM', 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('appointments');

        if (Schema::hasColumn('reviews', 'is_verified')) {
            Schema::table('reviews', function (Blueprint $table) {
                $table->dropColumn('is_verified');
            });
        }

        $columns = array_values(array_filter(
            ['latitude', 'longitude', 'live_available', 'live_available_date'],
            fn (string $column) => Schema::hasColumn('doctors', $column)
        ));
        if ($columns) {
            Schema::table('doctors', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
        // support_hours setting wapas nahi hatayi jati, woh asal data hai.
    }
};
