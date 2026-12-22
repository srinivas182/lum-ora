import { describe, expect, it } from 'vitest';
import { checkCode, runCode, type CodeScene, type CodeTest, type RobotWorld } from './code';
import fixtures from './code.fixtures.json';

const worlds = fixtures.worlds as unknown as Record<string, RobotWorld>;

describe('Lumora Code (shared fixtures with the API)', () => {
  for (const f of fixtures.runs) {
    it(f.name, () => {
      const r = runCode(f.src, 'world' in f && f.world ? worlds[f.world] : undefined);
      const e = f.expect as Record<string, unknown>;
      expect(r.output).toEqual(e.output);
      expect(r.error).toEqual(e.error);
      if (e.uses) expect(r.uses).toEqual(e.uses);
      if (e.lines !== undefined) expect(r.lines).toBe(e.lines);
      if (e.robot) expect({ x: r.robot?.x, y: r.robot?.y, dir: r.robot?.dir }).toEqual(e.robot);
      if (e.painted) expect(Object.keys(r.painted).sort()).toEqual([...(e.painted as string[])].sort());
    });
  }
  for (const c of fixtures.checks) {
    it(`check: ${c.name}`, () => {
      const scene: CodeScene = { kind: c.scene.kind as 'robot' | 'output', worlds: (c.scene.worlds ?? []).map((w) => worlds[w] as RobotWorld) };
      const res = checkCode(scene, c.src, c.tests as CodeTest[]);
      expect(res.passed).toBe(c.passed);
      if (c.failed) expect(res.checks.filter((x) => !x.passed).map((x) => x.key)).toEqual(c.failed);
    });
  }
});
