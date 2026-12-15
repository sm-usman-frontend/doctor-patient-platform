<?php

use App\Support\PakistanLocations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Localhost feedback fixes:
 *  - cities mein district column
 *  - poore Pakistan ke shehar/qasbay purani database mein bhi aa jayein
 *    (sirf git pull + migrate/start-local se, dobara seed kiye baghair)
 *  - EasyPaisa/JazzCash account khali hon to hacker ke diye hue
 *    asal account bhar diye jayein, admin baad mein badal sakta hai
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cities', 'district')) {
            Schema::table('cities', function (Blueprint $table) {
                $table->string('district')->nullable()->after('name_ur');
            });
        }

        // Sirf maujooda (purani) database mein shehar bharo. Nayi
        // database mein yehi kaam LocationSeeder karta hai, aur
        // tests apna chhota data khud banate hain.
        if (DB::table('cities')->count() > 0) {
            PakistanLocations::seed();
        }

        $defaults = [
            'easypaisa_account_number' => '03148009273',
            'easypaisa_account_title' => 'USMAN ABBAS QURESHI',
            'jazzcash_account_number' => '03205584403',
            'jazzcash_account_title' => 'USMAN ABBAS QURESHI',
        ];
        foreach ($defaults as $key => $value) {
            $existing = DB::table('settings')->where('key', $key)->first();
            if (! $existing) {
                DB::table('settings')->insert([
                    'key' => $key, 'value' => $value,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif ($existing->value === null || trim((string) $existing->value) === '') {
                DB::table('settings')->where('key', $key)
                    ->update(['value' => $value, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cities', 'district')) {
            Schema::table('cities', function (Blueprint $table) {
                $table->dropColumn('district');
            });
        }
        // Shehar aur payment settings wapas nahi hataye jate, woh asal data hai.
    }
};
