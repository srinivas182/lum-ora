/**
 * Strength Map drawing helpers (Sprint 7C), shared so the website and the
 * apps draw the sparks, the map and the compass the same way.
 */

export interface Point { x: number; y: number }

/** −1…+1 (or null for "no evidence") to 0…1 for drawing. */
export function toUnit(value: number | null): number {
  if (value === null || Number.isNaN(value)) return 0;
  return Math.max(0, Math.min(1, (value + 1) / 2));
}

/** Point on axis `index` of `total`, starting at the top and going clockwise. */
export function compassPoint(index: number, total: number, unit: number, radius: number, center: Point = { x: radius, y: radius }): Point {
  const angle = -Math.PI / 2 + (index * 2 * Math.PI) / total;
  const r = Math.max(0, Math.min(1, unit)) * radius;
  return { x: round(center.x + r * Math.cos(angle)), y: round(center.y + r * Math.sin(angle)) };
}

/** SVG "points" for a polygon over every axis (e.g. interest or ability). */
export function compassPolygon(values: (number | null)[], radius: number, center: Point = { x: radius, y: radius }): string {
  return values.map((v, i) => { const p = compassPoint(i, values.length, toUnit(v), radius, center); return `${p.x},${p.y}`; }).join(' ');
}

/** How a spark looks for its glow (0 = no evidence yet … 3 = shines). */
export function sparkStyle(glow: number): { scale: number; opacity: number; rays: number } {
  const g = Math.max(0, Math.min(3, Math.round(glow)));
  const SPARKS = [{ scale: 0.7, opacity: 0.35, rays: 0 }, { scale: 0.85, opacity: 0.6, rays: 4 }, { scale: 1, opacity: 0.85, rays: 6 }, { scale: 1.15, opacity: 1, rays: 8 }] as const;
  return { ...SPARKS[g as 0 | 1 | 2 | 3] };
}

const CONFIDENCE = { low: 0, medium: 1, high: 2 } as const;

/** The area to talk about first: brightest glow, then the clearest picture, then the original order. */
export function topArea<T extends { glow: number; confidence: keyof typeof CONFIDENCE }>(areas: T[]): T | null {
  const lit = areas.filter((a) => a.glow > 0);
  if (lit.length === 0) return null;
  return lit.reduce((best, a) => (a.glow > best.glow || (a.glow === best.glow && CONFIDENCE[a.confidence] > CONFIDENCE[best.confidence]) ? a : best));
}

function round(n: number): number {
  return Math.round(n * 100) / 100;
}
