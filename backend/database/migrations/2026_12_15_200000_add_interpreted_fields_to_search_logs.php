<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 smart search: search_logs mein pehchani gayi maloomat
 * (specialization, city, province, naam) aur similar-results flag,
 * taake admin zero-result searches dekh kar naye alias add kar sakay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('specialization_id')->nullable()->index();
            $table->unsignedBigInteger('city_id')->nullable()->index();
            $table->unsignedBigInteger('province_id')->nullable()->index();
            $table->string('name_query')->nullable();
            $table->boolean('similar_results')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('search_logs', function (Blueprint $table) {
            $table->dropColumn([
                'specialization_id', 'city_id', 'province_id',
                'name_query', 'similar_results',
            ]);
        });
    }
};
