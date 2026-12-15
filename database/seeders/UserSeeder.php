<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();

        $users = [
            [
                'name' => 'Administrator',
                'username' => 'admin',
                'email' => 'admin@bps3574.local',
                'no_hp' => '6281234567890',
                'role' => 'admin',
                'password' => Hash::make('Admin#2026'),
                'is_active' => true,
                'must_change_password' => false,
                'email_verified_at' => $now,
            ],
            [
                'name' => 'Petugas Satu',
                'username' => 'petugas1',
                'email' => 'petugas1@bps3574.local',
                'no_hp' => '6281234567891',
                'role' => 'petugas',
                'password' => Hash::make('Petugas#2026'),
                'is_active' => true,
                'must_change_password' => true,
                'email_verified_at' => $now,
            ],
            [
                'name' => 'Petugas Dua',
                'username' => 'petugas2',
                'email' => 'petugas2@bps3574.local',
                'no_hp' => '6281234567892',
                'role' => 'petugas',
                'password' => Hash::make('Petugas#2026'),
                'is_active' => true,
                'must_change_password' => true,
                'email_verified_at' => $now,
            ],
            [
                'name' => 'Petugas Tiga',
                'username' => 'petugas3',
                'email' => 'petugas3@bps3574.local',
                'no_hp' => '6281234567893',
                'role' => 'petugas',
                'password' => Hash::make('Petugas#2026'),
                'is_active' => true,
                'must_change_password' => true,
                'email_verified_at' => $now,
            ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['username' => $user['username']],
                $user
            );
        }
    }
}