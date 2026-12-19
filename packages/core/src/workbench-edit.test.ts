import { describe, expect, it } from 'vitest';
import type { Scene } from './workbench';
import { partAt, placeAt, removeAt, stepDone, toolsFor, weakSpans } from './workbench-edit';

const river: Scene = { width: 12, height: 6, ground: [3, 3, 3, 0, 0, 0, 0, 0, 0, 3, 3, 3], road: 3 };

describe('workbench editing', () => {
  it('lists every part a challenge offers', () => {
    const tools = toolsFor([{ kind: 'pier', materials: ['wood'], lengths: [2, 3] }, { kind: 'beam', materials: ['steel'], lengths: [4], depths: [1, 2] }, { kind: 'brace', materials: ['wood'] }]);
    expect(tools.map((t) => `${t.kind}:${t.material}:${t.length}:${t.depth}`)).toEqual(['pier:wood:2:1', 'pier:wood:3:1', 'beam:steel:4:1', 'beam:steel:4:2', 'brace:wood:1:1']);
  });
  it('places only where a part fits and removes by any of its cells', () => {
    const pier = { kind: 'pier' as const, material: 'concrete' as const, length: 3, depth: 1 };
    const d = placeAt(river, [], pier, 5, 0)!;
    expect(d).toHaveLength(1);
    expect(placeAt(river, d, pier, 5, 1)).toBeNull(); // overlaps
    expect(placeAt(river, d, pier, 1, 0)).toBeNull(); // inside the bank
    expect(partAt(d, 5, 2)).toBe(0);
    expect(removeAt(d, 5, 2)).toEqual([]);
  });
  it('checks steps live', () => {
    const d = [{ kind: 'pier' as const, material: 'concrete' as const, length: 3, depth: 1, x: 5, y: 0 }];
    expect(stepDone(river, d, { key: 'placed', kind: 'pier', min: 1 })).toBe(true);
    expect(stepDone(river, d, { key: 'reach' })).toBe(false);
    expect(stepDone(river, [], null)).toBe(false);
  });
  it('picks out the spans that could not carry the load', () => {
    expect(weakSpans([{ from: 2, to: 5, carries: 4 }, { from: 6, to: 9, carries: 12 }], 10)).toEqual([{ from: 2, to: 5 }]);
  });
});
