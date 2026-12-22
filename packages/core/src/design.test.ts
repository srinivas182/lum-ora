import { describe, expect, it } from 'vitest';
import { checkDesign, contrast, type DesignDoc, type DesignScene, type DesignTest } from './design';
import fixtures from './design.fixtures.json';

describe('design checks (shared fixtures with the API)', () => {
  for (const c of fixtures.contrast) {
    it(`contrast ${c.a} on ${c.b}`, () => expect(contrast(c.a, c.b)).toBe(c.ratio));
  }
  for (const f of fixtures.cases) {
    it(f.name, () => {
      const r = checkDesign(fixtures.scene as DesignScene, f.doc as unknown as DesignDoc, f.tests as DesignTest[]);
      expect(r.passed).toBe(f.passed);
      if ('failed' in f && f.failed) expect(r.checks.filter((x) => !x.passed).map((x) => x.key)).toEqual(f.failed);
      if ('bad' in f && f.bad) expect(r.checks.find((x) => x.key === 'contrast')?.ids).toEqual(f.bad);
      if ('outside' in f && f.outside) expect(r.checks.find((x) => x.key === 'inside')?.ids).toEqual(f.outside);
      if ('colours' in f && f.colours) expect(r.stats.colours).toBe(f.colours);
      if ('worst' in f && f.worst) expect(r.stats.worst_contrast).toBe(f.worst);
    });
  }
});
