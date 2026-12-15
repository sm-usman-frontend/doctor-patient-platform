<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CoreSeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_seeders_insert_locations_specializations_and_settings(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(7, DB::table('provinces')->count());
        $this->assertGreaterThanOrEqual(300, DB::table('cities')->count());
        $this->assertSame(20, DB::table('specializations')->count());
        $this->assertDatabaseHas('city_aliases', ['normalized_alias' => 'پشاور']);
        $this->assertDatabaseHas('specialization_aliases', ['normalized_alias' => 'dil']);
        $this->assertDatabaseHas('specialization_aliases', ['normalized_alias' => 'bachon']);
        $this->assertDatabaseHas('settings', ['key' => 'subscription_fee', 'value' => '1000']);
        $this->assertDatabaseHas('settings', ['key' => 'grace_days', 'value' => '3']);
    }
}
