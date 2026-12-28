import { describe, expect, it } from 'vitest';
import { checkVenture, type VenturePlan, type VentureScene, type VentureTest } from './venture';
import fixtures from './venture.fixtures.json';

describe('venture checks (shared fixtures with the API)', () => {
  for (const f of fixtures.cases) {
    it(f.name, () => {
      const r = checkVenture(fixtures.scene as VentureScene, f.plan as unknown as VenturePlan, f.tests as VentureTest[]);
      expect(r.passed).toBe(f.passed);
      if ('failed' in f && f.failed) expect(r.checks.filter((x) => !x.passed).map((x) => x.key)).toEqual(f.failed);
      expect(r.stats).toEqual(f.stats);
    });
  }
});
