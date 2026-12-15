<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('email');
            $table->enum('role', ['user', 'doctor', 'admin'])->default('user')->index()->after('phone');
            $table->string('preferred_locale', 10)->default('en')->after('role');
            $table->boolean('must_change_password')->default(false)->after('preferred_locale');
            $table->enum('status', ['active', 'suspended', 'locked'])->default('active')->index()->after('must_change_password');
            $table->softDeletes();
        });

        Schema::create('provinces', function (Blueprint $table) {
            $table->id();
            $table->string('name_en')->unique();
            $table->string('name_ur')->nullable();
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('province_id')->constrained()->cascadeOnDelete();
            $table->string('name_en');
            $table->string('name_ur')->nullable();
            $table->string('slug')->unique();
            $table->timestamps();
            $table->index(['province_id', 'name_en']);
        });

        Schema::create('city_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->string('alias');
            $table->string('normalized_alias')->index();
            $table->timestamps();
            $table->unique(['city_id', 'normalized_alias']);
        });

        Schema::create('specializations', function (Blueprint $table) {
            $table->id();
            $table->string('name_en')->unique();
            $table->string('name_ur')->nullable();
            $table->string('name_roman')->nullable();
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('specialization_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('specialization_id')->constrained()->cascadeOnDelete();
            $table->string('alias');
            $table->string('normalized_alias')->index();
            $table->string('language', 10)->nullable();
            $table->timestamps();
            $table->unique(['specialization_id', 'normalized_alias']);
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('name_ur')->nullable();
            $table->string('slug')->unique()->nullable();
            $table->foreignId('specialization_id')->constrained()->restrictOnDelete();
            $table->string('qualifications');
            $table->string('pmdc_number')->nullable()->index();
            $table->boolean('pmdc_verified')->default(false);
            $table->unsignedSmallInteger('experience_years')->default(0);
            $table->string('clinic_name')->nullable();
            $table->text('address');
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('fee')->nullable();
            $table->text('about');
            $table->text('about_ur')->nullable();
            $table->boolean('consultation_in_clinic')->default(true);
            $table->boolean('consultation_online')->default(false);
            $table->string('profile_image')->nullable();
            $table->string('clinic_image')->nullable();
            $table->string('clinic_video')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'suspended', 'expired'])->default('pending')->index();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('subscription_started_at')->nullable();
            $table->timestamp('subscription_ends_at')->nullable()->index();
            $table->timestamp('grace_ends_at')->nullable()->index();
            $table->enum('subscription_status', ['pending', 'active', 'expiring_soon', 'grace_period', 'expired', 'locked', 'pending_renewal'])->default('pending')->index();
            $table->decimal('rating_avg', 3, 2)->default(0)->index();
            $table->unsignedInteger('rating_count')->default(0);
            $table->text('search_text')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'city_id', 'specialization_id'], 'doctors_status_city_spec_idx');
        });

        // MySQL par FULLTEXT index, SQLite tests par skip.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE doctors ADD FULLTEXT INDEX doctors_search_text_fulltext (search_text)');
        }

        Schema::create('doctor_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0=Sunday ... 6=Saturday
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['doctor_id', 'day_of_week', 'is_active']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->boolean('is_hidden')->default(false)->index();
            $table->timestamps();
            $table->unique(['doctor_id', 'user_id']);
            $table->index(['doctor_id', 'is_hidden', 'created_at']);
        });

        Schema::create('registration_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['first_registration', 'renewal'])->default('first_registration')->index();
            $table->enum('method', ['easypaisa', 'jazzcash']);
            $table->unsignedInteger('amount');
            $table->string('screenshot_path')->nullable();
            $table->enum('status', ['pending', 'verified', 'rejected'])->default('pending')->index();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('search_logs', function (Blueprint $table) {
            $table->id();
            $table->string('query');
            $table->string('normalized_query')->nullable()->index();
            $table->unsignedInteger('results_count')->default(0);
            $table->string('locale', 10)->nullable();
            $table->timestamps();
        });

        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type')->index();
            $table->string('title');
            $table->text('message');
            $table->boolean('is_read')->default(false)->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('doctor_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sent_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message_en');
            $table->text('message_ur')->nullable();
            $table->boolean('is_read')->default(false)->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->string('action')->index();
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('doctor_messages');
        Schema::dropIfExists('admin_notifications');
        Schema::dropIfExists('search_logs');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('registration_payments');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('doctor_availabilities');
        Schema::dropIfExists('doctors');
        Schema::dropIfExists('specialization_aliases');
        Schema::dropIfExists('specializations');
        Schema::dropIfExists('city_aliases');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('provinces');

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['phone', 'role', 'preferred_locale', 'must_change_password', 'status']);
        });
    }
};
