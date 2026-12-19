/**
 * Workbench editing helpers (Sprint 9B/9C), shared by the website and the app
 * so building feels the same everywhere: placing and removing parts on the
 * grid, live step checks, and which parts a challenge offers.
 */
import { cells, runTests, validate, type AllowedPart, type Material, type PartKind, type Placement, type Scene, type TestSpec } from './workbench';

export interface Tool { kind: PartKind; material: Material; length: number; depth: number }

/** Every concrete part a challenge offers, in a stable order. */
export function toolsFor(allowed: AllowedPart[]): Tool[] {
  const out: Tool[] = [];
  for (const a of allowed) {
    const lengths = a.kind === 'beam' || a.kind === 'pier' ? (a.lengths ?? [1, 2, 3, 4]) : [1];
    const depths = a.kind === 'beam' ? (a.depths ?? [1]) : [1];
    for (const material of a.materials) for (const length of lengths) for (const depth of depths) out.push({ kind: a.kind, material, length, depth });
  }
  return out;
}

/** The index of the part covering a cell, or -1. */
export function partAt(design: Placement[], x: number, y: number): number {
  return design.findIndex((p) => cells(p).some(([cx, cy]) => cx === x && cy === y));
}

/** Place a tool with its first cell at (x, y). Returns the new design, or null if it would not fit. */
export function placeAt(scene: Scene, design: Placement[], tool: Tool, x: number, y: number, z = 1): Placement[] | null {
  const part: Placement = { ...tool, x, y, z };
  const next = [...design, part];
  return validate(scene, next).length === 0 ? next : null;
}

export function removeAt(design: Placement[], x: number, y: number): Placement[] {
  const i = partAt(design, x, y);
  return i < 0 ? design : design.filter((_, k) => k !== i);
}

export type StepCheck = TestSpec | { key: 'placed'; kind: PartKind; min: number };

/** Whether a step's live check is met by the current design (no server needed; the real test runs on the server). */
export function stepDone(scene: Scene, design: Placement[], check: StepCheck | null | undefined): boolean {
  if (!check) return false;
  if (check.key === 'placed') return design.filter((p) => p.kind === check.kind).length >= check.min;
  return runTests(scene, design, [check as TestSpec]).checks.filter((c) => c.key !== 'supported').every((c) => c.passed) && design.length > 0;
}

/** Spans that failed the last load test, for highlighting. */
export function weakSpans(spans: { from: number; to: number; carries: number }[], load: number | null): { from: number; to: number }[] {
  return load === null ? [] : spans.filter((s) => s.carries < load).map(({ from, to }) => ({ from, to }));
}
