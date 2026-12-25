<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Runs on every production start (see Dockerfile). Safe to repeat:
 * - adds any missing provinces;
 * - creates the first admin from ADMIN_EMAIL / ADMIN_PASSWORD only when no admin
 *   exists yet. It never changes an existing admin's password.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CitySeeder::class);

        if (User::where('role', 'admin')->exists()) {
            return;
        }

        $email = strtolower(trim((string) env('ADMIN_EMAIL')));
        $password = (string) env('ADMIN_PASSWORD');

        // Say what is wrong, never the values themselves.
        $problem = match (true) {
            $email === '' => 'ADMIN_EMAIL is empty',
            !filter_var($email, FILTER_VALIDATE_EMAIL) => 'ADMIN_EMAIL is not a valid email address',
            $password === '' => 'ADMIN_PASSWORD is empty',
            strlen($password) < 10 => 'ADMIN_PASSWORD is shorter than 10 characters',
            User::whereRaw('LOWER(email) = ?', [$email])->exists() => 'ADMIN_EMAIL already belongs to a customer or shop owner account; use another email',
            default => null,
        };
        if ($problem) {
            $this->command?->warn("No admin created: {$problem}.");
            return;
        }

        User::create([
            'name' => 'Admin',
            'email' => $email,
            'phone' => env('ADMIN_PHONE', '+855 00 000 000'),
            'password' => Hash::make($password),
            'role' => 'admin',
            'is_verified' => true,
        ]);

        $this->command?->info('Admin account created.');
    }
}
