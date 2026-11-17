<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Creates one sample account per role and nothing else (no fake records).
     * Safe to run more than once. Change or delete these accounts before a public deployment.
     * The password comes from SAMPLE_ACCOUNT_PASSWORD in .env (default: "password").
     */
    public function run(): void
    {
        $password = bcrypt(env('SAMPLE_ACCOUNT_PASSWORD', 'password'));

        $samples = [
            ['manager@manager.com', 'The Manager', 'user', true],
            ['librarian@test.com', 'Lena Librarian', 'librarian', false],
            ['faculty@test.com', 'Frank Faculty', 'faculty', false],
            ['student@test.com', 'Sam Student', 'user', false],
            ['juan@test.com', 'Juan', 'user', false],
        ];

        foreach ($samples as [$email, $name, $role, $isManager]) {
            User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => $password, 'role' => $role, 'is_manager' => $isManager],
            );
        }
    }
}
