<?php

use App\Domain\Workbench\Code\CodeEngine;
use App\Domain\Workbench\Code\LumoraCode;

/** The server runs Lumora Code exactly like the browser and app (shared fixtures with packages/core). */
$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/core/src/code.fixtures.json'), true);

foreach ($fixtures['runs'] as $f) {
    it('runs: '.$f['name'], function () use ($f, $fixtures) {
        $r = (new LumoraCode)->run($f['src'], isset($f['world']) ? $fixtures['worlds'][$f['world']] : null);
        $e = $f['expect'];
        expect($r['output'])->toBe($e['output'])->and($r['error'])->toEqual($e['error']);
        if (isset($e['uses'])) {
            expect($r['uses'])->toBe($e['uses']);
        }
        if (isset($e['lines'])) {
            expect($r['lines'])->toBe($e['lines']);
        }
        if (isset($e['robot'])) {
            expect(['x' => $r['robot']['x'], 'y' => $r['robot']['y'], 'dir' => $r['robot']['dir']])->toBe($e['robot']);
        }
        if (isset($e['painted'])) {
            $got = array_keys($r['painted']);
            sort($got);
            $want = $e['painted'];
            sort($want);
            expect($got)->toBe($want);
        }
    });
}

foreach ($fixtures['checks'] as $c) {
    it('checks: '.$c['name'], function () use ($c, $fixtures) {
        $scene = ['kind' => $c['scene']['kind'], 'worlds' => array_map(fn ($w) => $fixtures['worlds'][$w], $c['scene']['worlds'] ?? [])];
        $res = (new CodeEngine)->check($scene, $c['src'], $c['tests']);
        expect($res['passed'])->toBe($c['passed']);
        if (isset($c['failed'])) {
            expect(array_values(array_map(fn ($x) => $x['key'], array_filter($res['checks'], fn ($x) => ! $x['passed']))))->toBe($c['failed']);
        }
    });
}
