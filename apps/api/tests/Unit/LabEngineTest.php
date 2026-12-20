<?php

use App\Domain\Workbench\LabEngine;

$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/core/src/labs.fixtures.json'), true);

it('runs each model like the client', function (string $model, array $inputs, array $expected) {
    expect((new LabEngine)->run($model, $inputs))->toEqual($expected);
})->with(array_map(fn ($r) => [$r['model'], $r['inputs'], $r['expected']], $fixtures['runs']));

it('checks attempts like the client', function (array $f) {
    $r = (new LabEngine)->check($f['scene'], $f['design'], $f['tests']);
    expect($r['passed'])->toBe($f['expected']['passed'])->and($r['checks'])->toEqual($f['expected']['checks'])
        ->and($r['stats']['trials'])->toBe($f['expected']['stats']['trials'])->and($r['stats']['results'])->toEqual($f['expected']['stats']['results']);
})->with(array_combine(array_column($fixtures['checks'], 'name'), array_map(fn ($f) => [$f], $fixtures['checks'])));
