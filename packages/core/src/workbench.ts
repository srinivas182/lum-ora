/**
 * Skills Workbench engine (Sprint 9A, spec §4.1; S9-1, S9-2).
 *
 * One build model and one set of tests, shared by the website, the app and
 * (through a PHP port checked against `workbench.fixtures.json`) the server,
 * which re-runs every test before a challenge counts.
 *
 * Coordinates: x along the span (0 = left), y up (0 = the river bed or the
 * ground floor), z across the width (drawing only; tests ignore it).
 *
 * The rules are school-level and explained in plain words:
 * - A part needs something under it: the ground, or another supported part.
 * - A beam span between two supports carries strength × depth² ÷ span.
 *   A brace next to a support shortens the span it helps by one cell.
 * - A stack stays up while its centre of mass is over its base.
 */

export type PartKind = 'pier' | 'beam' | 'block' | 'brace';
export type Material = 'wood' | 'steel' | 'concrete' | 'stone';

export const MATERIALS: Record<Material, { strength: number; weight: number; cost: number }> = {
  wood: { strength: 12, weight: 1, cost: 1 },
  steel: { strength: 30, weight: 3, cost: 3 },
  concrete: { strength: 20, weight: 4, cost: 2 },
  stone: { strength: 8, weight: 3, cost: 1 },
};

export interface Placement {
  kind: PartKind;
  material: Material;
  /** Beams: cells along x (1–4). Piers: cells up (1–4). Blocks and braces: 1. */
  length: number;
  /** Beams: 1 or 2 cells deep (up). Others: 1. */
  depth: number;
  x: number;
  y: number;
  z?: number;
}

export interface Scene {
  width: number;
  height: number;
  depth?: number;
  /** Ground height per column: cells below it are earth. 0 = river bed or floor. */
  ground: number[];
  /** Bridges: the row the road (deck) runs on. */
  road?: number;
}

export type TestSpec =
  | { key: 'reach' }
  | { key: 'load'; load: number }
  | { key: 'stability'; height: number }
  | { key: 'limit'; parts?: number; budget?: number };

export interface AllowedPart { kind: PartKind; materials: Material[]; lengths?: number[]; depths?: number[] }

export interface Check { key: string; passed: boolean; message: string; params: Record<string, string | number> }
export interface TestResult { passed: boolean; checks: Check[]; stats: { parts: number; cost: number; height: number; spans: { from: number; to: number; carries: number }[] } }

const LIMITS = { length: [1, 4], depth: [1, 2] } as const;

/** Cells a part occupies. Beams lie along x (depth goes up); piers stand up; blocks and braces are one cell. */
export function cells(p: Placement): [number, number][] {
  const out: [number, number][] = [];
  if (p.kind === 'beam') {
    for (let i = 0; i < p.length; i++) for (let j = 0; j < p.depth; j++) out.push([p.x + i, p.y + j]);
  } else if (p.kind === 'pier') {
    for (let j = 0; j < p.length; j++) out.push([p.x, p.y + j]);
  } else {
    out.push([p.x, p.y]);
  }
  return out;
}

/** Problems that make a design impossible to place (outside, overlapping, in the earth, not an allowed part). */
export function validate(scene: Scene, design: Placement[], allowed?: AllowedPart[]): Check[] {
  const problems: Check[] = [];
  const taken = new Map<string, number>();
  design.forEach((p, i) => {
    const lengthOk = p.kind === 'beam' || p.kind === 'pier' ? Number.isInteger(p.length) && p.length >= LIMITS.length[0] && p.length <= LIMITS.length[1] : p.length === 1;
    const depthOk = p.kind === 'beam' ? Number.isInteger(p.depth) && p.depth >= LIMITS.depth[0] && p.depth <= LIMITS.depth[1] : p.depth === 1;
    if (!(p.material in MATERIALS) || !lengthOk || !depthOk) {
      problems.push({ key: 'part', passed: false, message: 'workbench.check.part', params: { n: i + 1 } });
      return;
    }
    if (allowed && !allowed.some((a) => a.kind === p.kind && a.materials.includes(p.material) && (!a.lengths || a.lengths.includes(p.length)) && (!a.depths || a.depths.includes(p.depth)))) {
      problems.push({ key: 'allowed', passed: false, message: 'workbench.check.allowed', params: { n: i + 1 } });
      return;
    }
    for (const [x, y] of cells(p)) {
      if (x < 0 || y < 0 || x >= scene.width || y >= scene.height) {
        problems.push({ key: 'outside', passed: false, message: 'workbench.check.outside', params: { n: i + 1 } });
        return;
      }
      if (y < (scene.ground[x] ?? 0)) {
        problems.push({ key: 'earth', passed: false, message: 'workbench.check.earth', params: { n: i + 1 } });
        return;
      }
      const k = `${x},${y}`;
      if (taken.has(k)) {
        problems.push({ key: 'overlap', passed: false, message: 'workbench.check.overlap', params: { n: i + 1, other: (taken.get(k) ?? 0) + 1 } });
        return;
      }
      taken.set(k, i);
    }
  });
  return problems;
}

/** Which parts are held up: by the ground, or by a held part below (braces also by a held part beside them). */
export function supported(scene: Scene, design: Placement[]): boolean[] {
  const held = design.map(() => false);
  const owner = new Map<string, number>();
  design.forEach((p, i) => cells(p).forEach(([x, y]) => owner.set(`${x},${y}`, i)));
  let changed = true;
  while (changed) {
    changed = false;
    design.forEach((p, i) => {
      if (held[i]) return;
      const ok = cells(p).some(([x, y]) => {
        if (y === (scene.ground[x] ?? 0)) return true;
        const below = owner.get(`${x},${y - 1}`);
        if (below !== undefined && below !== i && held[below] === true) return true;
        if (p.kind === 'brace') {
          return [x - 1, x + 1].some((sx) => {
            const side = owner.get(`${sx},${y}`);
            return side !== undefined && held[side] && design[side]!.kind === 'pier';
          }) || [x - 1, x + 1].some((sx) => y < (scene.ground[sx] ?? 0)); // beside the bank's earth
        }
        return false;
      });
      if (ok) {
        held[i] = true;
        changed = true;
      }
    });
  }
  return held;
}

/** The river (or gap): columns whose ground is below the road. */
export function gap(scene: Scene): { from: number; to: number } | null {
  const road = scene.road ?? 0;
  let from = -1;
  let to = -1;
  scene.ground.forEach((g, x) => {
    if (g < road) {
      if (from < 0) from = x;
      to = x;
    }
  });
  return from < 0 ? null : { from, to };
}

export function runTests(scene: Scene, design: Placement[], tests: TestSpec[], allowed?: AllowedPart[]): TestResult {
  const checks: Check[] = [];
  const invalid = validate(scene, design, allowed);
  const held = supported(scene, design);
  const cost = design.reduce((s, p) => s + cells(p).length * (MATERIALS[p.material]?.cost ?? 0), 0);
  const height = design.reduce((m, p) => Math.max(m, ...cells(p).map(([, y]) => y + 1)), 0);
  const stats = { parts: design.length, cost, height, spans: [] as { from: number; to: number; carries: number }[] };

  if (invalid.length > 0) return { passed: false, checks: invalid, stats };
  const floating = held.map((h, i) => (h ? -1 : i)).filter((i) => i >= 0);
  if (floating.length > 0) {
    checks.push({ key: 'supported', passed: false, message: 'workbench.check.floating', params: { n: floating.length } });
  } else if (design.length > 0) {
    checks.push({ key: 'supported', passed: true, message: 'workbench.check.supported', params: {} });
  }

  const road = scene.road ?? 0;
  const owner = new Map<string, number>();
  design.forEach((p, i) => cells(p).forEach(([x, y]) => owner.set(`${x},${y}`, i)));
  const deckAt = (x: number): number[] => design.map((p, i) => (p.kind === 'beam' && held[i] && p.y === road && x >= p.x && x < p.x + p.length ? i : -1)).filter((i) => i >= 0);

  for (const t of tests) {
    if (t.key === 'reach') {
      const g = gap(scene);
      const missing = g ? range(g.from, g.to).filter((x) => deckAt(x).length === 0) : [];
      checks.push(missing.length === 0
        ? { key: 'reach', passed: true, message: 'workbench.check.reach', params: {} }
        : { key: 'reach', passed: false, message: 'workbench.check.reach.gap', params: { n: missing.length } });
    }
    if (t.key === 'load') {
      const g = gap(scene);
      if (!g) continue;
      // Support columns along the road: the banks, and any held part right under the deck.
      const support = (x: number): boolean => (scene.ground[x] ?? 0) >= road || (() => {
        const below = owner.get(`${x},${road - 1}`);
        return below !== undefined && held[below] === true && design[below]!.kind !== 'brace';
      })();
      const brace = (x: number): boolean => {
        const b = owner.get(`${x},${road - 1}`);
        return b !== undefined && held[b] === true && design[b]!.kind === 'brace';
      };
      const points = range(g.from - 1, g.to + 1).filter(support);
      let worst: { from: number; to: number; carries: number } | null = null;
      for (let k = 0; k + 1 < points.length; k++) {
        const s1 = points[k]!;
        const s2 = points[k + 1]!;
        if (s2 - s1 < 2) continue; // adjacent supports: nothing hangs between them
        const span = Math.max(1, s2 - s1 - (brace(s1 + 1) ? 1 : 0) - (brace(s2 - 1) ? 1 : 0));
        // One beam must rest on both supports; a joint with nothing under it carries nothing.
        const beams = design.map((p, i) => ({ p, i })).filter(({ p, i }) => p.kind === 'beam' && held[i] && p.y === road && p.x <= s1 && p.x + p.length - 1 >= s2);
        const carries = beams.length === 0 ? 0 : Math.max(...beams.map(({ p }) => Math.floor((MATERIALS[p.material].strength * p.depth * p.depth * 10) / span) / 10));
        const s = { from: s1, to: s2, carries };
        stats.spans.push(s);
        if (carries < t.load && (!worst || carries < worst.carries)) worst = s;
      }
      checks.push(worst === null
        ? { key: 'load', passed: true, message: 'workbench.check.load', params: { load: t.load } }
        : worst.carries === 0
          ? { key: 'load', passed: false, message: 'workbench.check.load.joint', params: { from: worst.from, to: worst.to } }
          : { key: 'load', passed: false, message: 'workbench.check.load.sag', params: { carries: worst.carries, load: t.load, from: worst.from, to: worst.to } });
    }
    if (t.key === 'stability') {
      const base = design.filter((p, i) => held[i] && cells(p).some(([x, y]) => y === (scene.ground[x] ?? 0))).flatMap((p) => cells(p).map(([x]) => x));
      let mass = 0;
      let moment = 0;
      for (const p of design) {
        for (const [x] of cells(p)) {
          const w = MATERIALS[p.material]?.weight ?? 1;
          mass += w;
          moment += w * (x + 0.5);
        }
      }
      const com = mass > 0 ? moment / mass : 0;
      const over = base.length > 0 && com >= Math.min(...base) && com <= Math.max(...base) + 1;
      checks.push(over
        ? { key: 'balance', passed: true, message: 'workbench.check.balance', params: {} }
        : { key: 'balance', passed: false, message: 'workbench.check.topple', params: {} });
      checks.push(height >= t.height
        ? { key: 'height', passed: true, message: 'workbench.check.height', params: { height: t.height } }
        : { key: 'height', passed: false, message: 'workbench.check.height.short', params: { height, target: t.height } });
    }
    if (t.key === 'limit') {
      if (t.parts !== undefined) {
        checks.push(design.length <= t.parts
          ? { key: 'parts', passed: true, message: 'workbench.check.parts', params: { n: design.length, max: t.parts } }
          : { key: 'parts', passed: false, message: 'workbench.check.parts.over', params: { n: design.length, max: t.parts } });
      }
      if (t.budget !== undefined) {
        checks.push(cost <= t.budget
          ? { key: 'budget', passed: true, message: 'workbench.check.budget', params: { cost, budget: t.budget } }
          : { key: 'budget', passed: false, message: 'workbench.check.budget.over', params: { cost, budget: t.budget } });
      }
    }
  }
  return { passed: design.length > 0 && checks.every((c) => c.passed), checks, stats };
}

function range(a: number, b: number): number[] {
  const out: number[] = [];
  for (let i = a; i <= b; i++) out.push(i);
  return out;
}
