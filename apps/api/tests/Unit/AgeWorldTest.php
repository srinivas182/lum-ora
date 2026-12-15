<?php

use App\Domain\Learners\AgeWorld;
use Illuminate\Support\Carbon;

it('maps ages to the three worlds', function (int $age, AgeWorld $world) {
    expect(AgeWorld::forAge($age))->toBe($world);
})->with([
    [1, AgeWorld::Little], [7, AgeWorld::Little], [8, AgeWorld::Rising],
    [13, AgeWorld::Rising], [14, AgeWorld::Future], [18, AgeWorld::Future], [19, AgeWorld::Future],
]);

it('switches world exactly on the 8th and 14th birthdays', function () {
    $dob = Carbon::create(2018, 6, 10);
    expect(AgeWorld::forBirthDate($dob, Carbon::create(2026, 6, 9)))->toBe(AgeWorld::Little)
        ->and(AgeWorld::forBirthDate($dob, Carbon::create(2026, 6, 10)))->toBe(AgeWorld::Rising)
        ->and(AgeWorld::forBirthDate(Carbon::create(2012, 1, 31), Carbon::create(2026, 1, 31)))->toBe(AgeWorld::Future);
});

it('names the worlds as in Design D v2.1', function () {
    expect(AgeWorld::Little->worldName())->toBe('Sunny Clay')
        ->and(AgeWorld::Rising->worldName())->toBe('Sunrise Trail')
        ->and(AgeWorld::Future->worldName())->toBe('The Studio')
        ->and(AgeWorld::Rising->toArray())->toMatchArray(['from' => 8, 'to' => 13]);
});
