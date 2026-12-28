<?php

use App\Domain\Workbench\VentureEngine;

/** The server checks venture plans exactly like the browser and app (shared fixtures with packages/core). */
$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/core/src/venture.fixtures.json'), true);

foreach ($fixtures['cases'] as $f) {
    it('venture: '.$f['name'], function () use ($f, $fixtures) {
        $r = (new VentureEngine)->check($fixtures['scene'], $f['plan'], $f['tests']);
        expect($r['passed'])->toBe($f['passed']);
        if (isset($f['failed'])) {
            expect(array_values(array_map(fn ($x) => $x['key'], array_filter($r['checks'], fn ($x) => ! $x['passed']))))->toBe($f['failed']);
        }
        expect($r['stats'])->toBe($f['stats']);
    });
}

it('cleans a plan to the known fields and limits', function () {
    $clean = (new VentureEngine)->clean(['idea' => ['name' => str_repeat('a', 80), 'extra' => 'x'], 'price' => ['cost' => '5', 'price' => 7], 'customer' => ['notes' => array_fill(0, 9, ['person' => 'A', 'said' => 'b'])], 'pitch' => ['no']]);
    expect(mb_strlen($clean['idea']['name']))->toBe(40)->and($clean['price']['cost'])->toBeNull()->and($clean['price']['price'])->toBe(7)
        ->and($clean['customer']['notes'])->toHaveCount(6)->and($clean['pitch'])->toBe('')->and($clean['idea'])->not->toHaveKey('extra');
});
