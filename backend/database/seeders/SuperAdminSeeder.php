<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $name = trim((string) config('auth.admin.name'));
        $email = Str::lower(trim((string) config('auth.admin.email')));
        $password = (string) config('auth.admin.password');

        if ($name === '' || $email === '' || $password === '') {
            $this->command?->warn(
                'Super Admin nahi banaya gaya: .env mein ADMIN_NAME, ADMIN_EMAIL aur ADMIN_PASSWORD set karein.'
            );

            return;
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'role' => 'admin',
                'preferred_locale' => 'en',
                'status' => 'active',
                'must_change_password' => false,
            ]
        );

        $this->command?->info('Super Admin tayyar hai: '.$email);
    }
}
