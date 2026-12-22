<?php

use App\Domain\Workbench\DesignEngine;

/** The server checks designs exactly like the browser and app (shared fixtures with packages/core). */
$fixtures = json_decode((string) file_get_contents(__DIR__.'/../../../../packages/core/src/design.fixtures.json'), true);

foreach ($fixtures['contrast'] as $c) {
    it("contrast {$c['a']} on {$c['b']}", fn () => expect(DesignEngine::contrast($c['a'], $c['b']))->toEqual($c['ratio']));
}

foreach ($fixtures['cases'] as $f) {
    it('design: '.$f['name'], function () use ($f, $fixtures) {
        $r = (new DesignEngine)->check($fixtures['scene'], $f['doc'], $f['tests']);
        expect($r['passed'])->toBe($f['passed']);
        if (isset($f['failed'])) {
            expect(array_values(array_map(fn ($x) => $x['key'], array_filter($r['checks'], fn ($x) => ! $x['passed']))))->toBe($f['failed']);
        }
        if (isset($f['bad'])) {
            expect(collect($r['checks'])->firstWhere('key', 'contrast')['ids'])->toBe($f['bad']);
        }
        if (isset($f['outside'])) {
            expect(collect($r['checks'])->firstWhere('key', 'inside')['ids'])->toBe($f['outside']);
        }
        if (isset($f['colours'])) {
            expect($r['stats']['colours'])->toBe($f['colours']);
        }
        if (isset($f['worst'])) {
            expect($r['stats']['worst_contrast'])->toEqual($f['worst']);
        }
    });
}
