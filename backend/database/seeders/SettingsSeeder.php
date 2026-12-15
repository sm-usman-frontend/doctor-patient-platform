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
            // Super Admin baad mein panel se bharega, code mein hardcode nahi.
            'easypaisa_account_number' => '',
            'easypaisa_account_title' => '',
            'jazzcash_account_number' => '',
            'jazzcash_account_title' => '',
        ];

        foreach ($settings as $key => $value) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }
}
