/**
 * Venture builder (Sprint 23A, S23-1..3): the plan data and the checks,
 * shared by the browser, the app and the API
 * (app/Domain/Workbench/VentureEngine.php). Both pass venture.fixtures.json.
 *
 * Money is entered in rand and worked out in whole cents, so the browser,
 * the app and the server always get the same numbers.
 */

export type VentureSection = 'idea' | 'customer' | 'price' | 'pitch';
export interface VentureNote { person: string; said: string }
export interface VenturePlan {
  idea: { name: string; problem: string; solution: string };
  customer: { who: string; where: string; notes: VentureNote[] };
  price: { cost: number | null; price: number | null; fixed: number | null; units: number | null };
  pitch: string;
}
export interface VentureScene { sections: VentureSection[] }
export type VentureTest =
  | { key: 'idea' }
  | { key: 'customer'; notes?: number }
  | { key: 'price'; margin?: number; breakeven?: boolean }
  | { key: 'pitch'; min: number; max: number };
export interface VentureCheck { key: string; passed: boolean; message: string; params: Record<string, number | string> }
export interface VentureStats { profit_cents: number | null; margin: number | null; breakeven: number | null; monthly_cents: number | null; words: number; notes: number }
export interface VentureResult { passed: boolean; checks: VentureCheck[]; stats: VentureStats }

export const VENTURE_LIMITS = { name: 40, text: 300, person: 40, said: 200, notes: 6, pitch: 1200, money: 1_000_000, units: 100_000 };
export const VENTURE_SECTIONS: VentureSection[] = ['idea', 'customer', 'price', 'pitch'];

/** Length in characters (code points, as PHP's mb_strlen). */
export const chars = (s: unknown): number => Array.from(String(s ?? '').trim()).length;
/** Words split on plain whitespace. */
export const words = (s: unknown): number => String(s ?? '').trim().split(/[ \t\r\n]+/).filter((w) => w !== '').length;

export function blankVenture(): VenturePlan {
  return { idea: { name: '', problem: '', solution: '' }, customer: { who: '', where: '', notes: [] }, price: { cost: null, price: null, fixed: null, units: null }, pitch: '' };
}

const cents = (v: unknown): number | null => (typeof v === 'number' && Number.isFinite(v) && v >= 0 && v <= VENTURE_LIMITS.money ? Math.round(v * 100) : null);
const count = (v: unknown): number | null => (typeof v === 'number' && Number.isInteger(v) && v >= 0 && v <= VENTURE_LIMITS.units ? v : null);

/** The live numbers panel. */
export function ventureNumbers(plan: VenturePlan): VentureStats {
  const p = plan.price ?? ({} as VenturePlan['price']);
  const cost = cents(p.cost);
  const price = cents(p.price);
  const fixed = cents(p.fixed) ?? 0;
  const units = count(p.units);
  const profit = cost !== null && price !== null ? price - cost : null;
  const margin = profit !== null && price !== null && price > 0 ? Math.trunc((profit * 100) / price) : null;
  const breakeven = profit !== null && profit > 0 ? (fixed === 0 ? 0 : Math.ceil(fixed / profit)) : null;
  const monthly = profit !== null && units !== null ? units * profit - fixed : null;
  const notes = (plan.customer?.notes ?? []).filter((n) => chars(n?.person) >= 1 && chars(n?.said) >= 10).length;
  return { profit_cents: profit, margin, breakeven, monthly_cents: monthly, words: words(plan.pitch), notes };
}

const check = (key: string, passed: boolean, message: string, params: Record<string, number | string> = {}): VentureCheck => ({ key, passed, message, params });

export function checkVenture(_scene: VentureScene, plan: VenturePlan, tests: VentureTest[]): VentureResult {
  const stats = ventureNumbers(plan);
  const checks: VentureCheck[] = [];
  for (const t of tests) {
    if (t.key === 'idea') {
      const missing = ([['name', 2], ['problem', 15], ['solution', 15]] as const).find(([k, min]) => chars(plan.idea?.[k]) < min);
      checks.push(missing ? check('idea', false, 'venture.check.idea.missing', { part: missing[0], min: missing[1] }) : check('idea', true, 'venture.check.idea'));
    }
    if (t.key === 'customer') {
      const need = t.notes ?? 0;
      if (chars(plan.customer?.who) < 10) checks.push(check('customer', false, 'venture.check.customer.who'));
      else checks.push(check('customer', true, 'venture.check.customer'));
      if (need > 0) checks.push(stats.notes >= need ? check('notes', true, 'venture.check.notes', { n: stats.notes }) : check('notes', false, 'venture.check.notes.short', { n: stats.notes, need }));
    }
    if (t.key === 'price') {
      const p = plan.price ?? ({} as VenturePlan['price']);
      if (cents(p.cost) === null || cents(p.price) === null || (t.breakeven && (count(p.units) === null || (p.fixed !== null && cents(p.fixed) === null)))) {
        checks.push(check('price', false, 'venture.check.numbers'));
        continue;
      }
      const profit = stats.profit_cents ?? 0;
      checks.push(profit > 0 ? check('price', true, 'venture.check.price', { profit: profit }) : check('price', false, 'venture.check.price.loss', { profit: profit }));
      if (t.margin !== undefined) {
        const m = stats.margin ?? 0;
        checks.push(m >= t.margin ? check('margin', true, 'venture.check.margin', { margin: m, target: t.margin }) : check('margin', false, 'venture.check.margin.low', { margin: m, target: t.margin }));
      }
      if (t.breakeven) {
        const units = count(p.units) ?? 0;
        if (stats.breakeven === null) checks.push(check('breakeven', false, 'venture.check.breakeven.never'));
        else checks.push(stats.breakeven <= units ? check('breakeven', true, 'venture.check.breakeven', { breakeven: stats.breakeven, units }) : check('breakeven', false, 'venture.check.breakeven.over', { breakeven: stats.breakeven, units }));
      }
    }
    if (t.key === 'pitch') {
      const n = stats.words;
      checks.push(n < t.min ? check('pitch', false, 'venture.check.pitch.short', { n, min: t.min }) : n > t.max ? check('pitch', false, 'venture.check.pitch.long', { n, max: t.max }) : check('pitch', true, 'venture.check.pitch', { n }));
    }
  }
  return { passed: checks.length > 0 && checks.every((c) => c.passed), checks, stats };
}

/** "R12.50" / "−R1.00" for a number of cents. */
export function formatRand(c: number | null | undefined): string {
  if (c === null || c === undefined) return '—';
  return `${c < 0 ? '−' : ''}R${(Math.abs(c) / 100).toFixed(2)}`;
}

/** Message variables for a check, with money shown in rand. */
export function ventureVars(check: VentureCheck): Record<string, string | number> {
  const v: Record<string, string | number> = { ...check.params };
  if (typeof v.profit === 'number') v.profit = formatRand(v.profit);
  return v;
}
