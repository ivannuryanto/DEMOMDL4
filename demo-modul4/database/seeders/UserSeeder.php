<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'user@example.com'],
            [
                'name' => 'User Demo',
                'password' => 'flipplay123',
                'role' => 'user',
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'creator@example.com'],
            [
                'name' => 'Creator Demo',
                'password' => 'flipplay123',
                'role' => 'creator',
            ]
        );
    }
}
