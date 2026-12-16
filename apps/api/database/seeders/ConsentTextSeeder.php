<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Models\ConsentText;
use Illuminate\Database\Seeder;

/**
 * Draft consent wording for the current policy version. Only missing rows are
 * created, so wording HQ or legal has edited is never overwritten on deploy.
 */
final class ConsentTextSeeder extends Seeder
{
    public function run(): void
    {
        foreach (ConsentPurpose::cases() as $purpose) {
            ConsentText::query()->firstOrCreate(
                ['policy_version' => ConsentLedger::POLICY_VERSION, 'purpose' => $purpose->value, 'locale' => 'en'],
                ['title' => $purpose->description(), 'body' => $purpose->explanation(), 'is_draft' => true],
            );
        }
    }
}
