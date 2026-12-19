<?php

use App\Domain\Workbench\WorkbenchEngine;

$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/core/src/workbench.fixtures.json'), true);

it('matches the shared fixture', function (array $f) {
    $r = (new WorkbenchEngine)->run($f['scene'], $f['design'], $f['tests'], $f['allowed'] ?? null);
    expect($r['passed'])->toBe($f['expected']['passed'])
        ->and($r['checks'])->toEqual($f['expected']['checks'])
        ->and($r['stats']['spans'])->toEqual($f['expected']['spans'])
        ->and([$r['stats']['cost'], $r['stats']['height']])->toBe([$f['expected']['cost'], $f['expected']['height']]);
})->with(array_combine(array_column($fixtures, 'name'), array_map(fn ($f) => [$f], $fixtures)));

it('refuses malformed parts instead of crashing', function () {
    $scene = ['width' => 4, 'height' => 4, 'ground' => [0, 0, 0, 0]];
    $r = (new WorkbenchEngine)->run($scene, [['kind' => 'rocket', 'material' => 'wood', 'length' => 1, 'depth' => 1, 'x' => 0, 'y' => 0], ['kind' => 'beam', 'material' => 'gold', 'length' => 9, 'depth' => 1, 'x' => 0, 'y' => 0]], [['key' => 'stability', 'height' => 1]]);
    expect($r['passed'])->toBeFalse()->and(array_column($r['checks'], 'key'))->toBe(['part', 'part']);
});
