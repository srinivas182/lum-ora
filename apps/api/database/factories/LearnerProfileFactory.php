<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LearnerProfile> */
class LearnerProfileFactory extends Factory
{
    protected $model = LearnerProfile::class;

    public function definition(): array
    {
        return [
            'guardian_user_id' => User::factory(),
            'first_name' => fake()->firstName(),
            'date_of_birth' => fake()->dateTimeBetween('-17 years', '-2 years')->format('Y-m-d'),
            'home_language' => 'en',
            'onboarded_at' => now(),
        ];
    }

    /** A learner who has not been through onboarding yet (Sprint 3C). */
    public function notOnboarded(): self
    {
        return $this->state(['onboarded_at' => null]);
    }

    public function aged(int $years): self
    {
        return $this->state(['date_of_birth' => now()->subYears($years)->subDays(10)->toDateString()]);
    }
}
