<?php

use App\Domain\Games\EarlyGames;

$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/core/src/games.fixtures.json'), true);

it('moves levels with the same rule as the apps', function (string $game, array $recent, int $expected) {
    expect(EarlyGames::levelAfter($game, $recent))->toBe($expected);
})->with(array_combine(array_column($fixtures['levels'], 'name'), array_map(fn (array $f): array => [$f['game'], $f['recent'], $f['expected']], $fixtures['levels'])));
