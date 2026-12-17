<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'subscription_fee' => '1000',
            'subscription_days' => '30',
            'grace_days' => '3',
            'admin_contact_phone' => '03205584403',
            'support_hours' => '9 AM - 9 PM',
            // Hacker ke diye hue asal account, admin panel se badle ja sakte hain.
            'easypaisa_account_number' => '03148009273',
            'easypaisa_account_title' => 'USMAN ABBAS QURESHI',
            'jazzcash_account_number' => '03205584403',
            'jazzcash_account_title' => 'USMAN ABBAS QURESHI',
        ];

        foreach ($settings as $key => $value) {
            $existing = DB::table('settings')->where('key', $key)->first();
            if (! $existing) {
                DB::table('settings')->insert([
                    'key' => $key, 'value' => $value,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif (($existing->value === null || $existing->value === '') && $value !== '') {
                // Khali purani setting default se bhar do, bhari hui na chhedo.
                DB::table('settings')->where('key', $key)
                    ->update(['value' => $value, 'updated_at' => now()]);
            }
        }
    }
}
