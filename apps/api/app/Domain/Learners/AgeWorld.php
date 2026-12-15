<?php

declare(strict_types=1);

namespace App\Domain\Learners;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The three Lumora age worlds. A learner moves world exactly on their 8th and
 * 14th birthdays. Must stay in sync with @lumora/core worldForAge().
 */
enum AgeWorld: string
{
    case Little = 'little';
    case Rising = 'rising';
    case Future = 'future';

    public static function forAge(int $age): self
    {
        return match (true) {
            $age < 8 => self::Little,
            $age < 14 => self::Rising,
            default => self::Future,
        };
    }

    public static function forBirthDate(CarbonInterface $dateOfBirth, ?CarbonInterface $on = null): self
    {
        $on ??= Carbon::today();

        return self::forAge((int) $dateOfBirth->diffInYears($on));
    }

    public function band(): string
    {
        return match ($this) {
            self::Little => 'Little Builders',
            self::Rising => 'Rising Builders',
            self::Future => 'Future Builders',
        };
    }

    public function worldName(): string
    {
        return match ($this) {
            self::Little => 'Sunny Clay',
            self::Rising => 'Sunrise Trail',
            self::Future => 'The Studio',
        };
    }

    /** @return array{0: int, 1: int} */
    public function ages(): array
    {
        return match ($this) {
            self::Little => [1, 7],
            self::Rising => [8, 13],
            self::Future => [14, 18],
        };
    }

    /** @return array{key: string, band: string, name: string, from: int, to: int} */
    public function toArray(): array
    {
        [$from, $to] = $this->ages();

        return ['key' => $this->value, 'band' => $this->band(), 'name' => $this->worldName(), 'from' => $from, 'to' => $to];
    }
}
