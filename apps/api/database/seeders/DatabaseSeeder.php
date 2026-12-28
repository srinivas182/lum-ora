<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Reference data only. Safe to run on every deploy (idempotent). */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesSeeder::class, CurriculumSeeder::class, ConsentTextSeeder::class, PlanSeeder::class, AvatarItemSeeder::class, StrengthMapSeeder::class, DiscoverySeeder::class, SparkCardSeeder::class, CareerLibrarySeeder::class, WorkbenchSeeder::class, CodingSkillSeeder::class, DesignSkillSeeder::class, EntrepreneurshipSkillSeeder::class, ExamPaperSeeder::class]);

        $email = config('lumora.hq_admin.email');
        $password = config('lumora.hq_admin.password');
        if (is_string($email) && $email !== '' && is_string($password) && $password !== '') {
            $admin = User::firstOrCreate(['email' => $email], ['name' => 'Lumora HQ', 'password' => $password]);
            $admin->assignRole(Role::HqAdmin->value);
        }
    }
}
