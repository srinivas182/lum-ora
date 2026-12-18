<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Billing\EntitlementCatalog;
use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * The three plans with the proposed prices and feature matrix (Sprint 2 spec,
 * D4). Only missing plans are created: HQ owns prices and features after that.
 */
final class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['key' => 'standard', 'name' => 'Standard', 'description' => 'Get started: onboarding, avatar, Strength Map and a taste of every door.', 'price_cents' => 0, 'is_free' => true, 'sort' => 1],
            ['key' => 'premium', 'name' => 'Premium', 'description' => 'Every lesson for their grade, full tests, Lum AI and all launch skills.', 'price_cents' => 4799, 'is_free' => false, 'sort' => 2],
            ['key' => 'platinum', 'name' => 'Platinum', 'description' => 'Everything in Premium, more Lum AI, full career tools and a live teacher credit each month.', 'price_cents' => 9699, 'is_free' => false, 'sort' => 3],
        ];

        foreach ($plans as $plan) {
            Plan::query()->firstOrCreate(['key' => $plan['key']], $plan + ['entitlements' => EntitlementCatalog::DEFAULTS[$plan['key']], 'interval' => 'month']);
        }
    }
}
