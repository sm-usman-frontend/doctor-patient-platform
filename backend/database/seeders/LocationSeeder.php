<?php

namespace Database\Seeders;

use App\Support\PakistanLocations;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        // Poore Pakistan ke shehar/qasbay ek hi dataset se aate hain.
        PakistanLocations::seed();
    }
}
