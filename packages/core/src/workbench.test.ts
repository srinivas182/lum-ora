import { describe, expect, it } from 'vitest';
import fixtures from './workbench.fixtures.json';
import { cells, gap, runTests, supported, type Placement, type Scene, type TestSpec, type AllowedPart } from './workbench';

describe('workbench engine (shared fixtures with the server)', () => {
  for (const f of fixtures as unknown as { name: string; scene: Scene; design: Placement[]; tests: TestSpec[]; allowed?: AllowedPart[]; expected: { passed: boolean; checks: unknown[]; spans: unknown[]; cost: number; height: number } }[]) {
    it(f.name, () => {
      const r = runTests(f.scene, f.design, f.tests, f.allowed);
      expect(r.passed).toBe(f.expected.passed);
      expect(r.checks).toEqual(f.expected.checks);
      expect(r.stats.spans).toEqual(f.expected.spans);
      expect([r.stats.cost, r.stats.height]).toEqual([f.expected.cost, f.expected.height]);
    });
  }
});

describe('workbench helpers', () => {
  const scene: Scene = { width: 12, height: 6, ground: [3, 3, 3, 0, 0, 0, 0, 0, 0, 3, 3, 3], road: 3 };
  it('finds the river between the banks', () => expect(gap(scene)).toEqual({ from: 3, to: 8 }));
  it('lays beams along x and stands piers up', () => {
    expect(cells({ kind: 'beam', material: 'wood', length: 3, depth: 2, x: 1, y: 3 })).toHaveLength(6);
    expect(cells({ kind: 'pier', material: 'wood', length: 3, depth: 1, x: 5, y: 0 })).toEqual([[5, 0], [5, 1], [5, 2]]);
  });
  it('holds a part up only through a chain to the ground', () => {
    const d: Placement[] = [{ kind: 'pier', material: 'wood', length: 3, depth: 1, x: 5, y: 0 }, { kind: 'beam', material: 'wood', length: 2, depth: 1, x: 5, y: 3 }, { kind: 'beam', material: 'wood', length: 1, depth: 1, x: 8, y: 4 }];
    expect(supported(scene, d)).toEqual([true, true, false]);
  });
});
