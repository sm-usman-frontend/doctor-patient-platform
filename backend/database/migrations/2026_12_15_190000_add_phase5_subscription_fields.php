<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_messages', function (Blueprint $table) {
            // admin, system_reminder, system_grace, system_locked, renewal_rejected
            $table->string('type')->default('admin')->index()->after('sent_by_admin_id');
            // Scheduler ek hi reminder dobara na banaye, is liye unique key.
            $table->string('dedupe_key')->nullable()->unique()->after('type');
            $table->timestamp('dismissed_at')->nullable()->after('read_at');
        });

        Schema::table('admin_notifications', function (Blueprint $table) {
            $table->string('dedupe_key')->nullable()->unique()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('doctor_messages', function (Blueprint $table) {
            $table->dropColumn(['type', 'dedupe_key', 'dismissed_at']);
        });
        Schema::table('admin_notifications', function (Blueprint $table) {
            $table->dropColumn('dedupe_key');
        });
    }
};
