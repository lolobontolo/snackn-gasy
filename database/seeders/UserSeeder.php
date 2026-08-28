<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Crée les comptes de base : un administrateur et un client.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'lolobontolo@gmail.com'],
            [
                'name' => 'Administrateur',
                'password' => env('ADMIN_PASSWORD', 'admin'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'usertest@gmail.mg'],
            [
                'name' => 'User Test',
                'password' => env('USER_PASSWORD', 'client'),
                'role' => 'client',
                'email_verified_at' => now(),
            ]
        );
    }
}
