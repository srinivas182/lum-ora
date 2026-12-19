/**
 * Question formats inside the coach and tests (Sprint 4B, S4-6).
 *
 * One definition for web, app and server: the body shape of each type, the
 * response a renderer sends, and `mark()`. The Laravel API mirrors this in
 * App\Domain\Content\Interactions and both run the same fixtures
 * (interactions.fixtures.json), so an answer is marked the same everywhere.
 * The server always re-marks.
 */

export type InteractionType =
  | 'multiple_choice'
  | 'numeric'
  | 'picture_choice'
  | 'drag_drop'
  | 'match'
  | 'build'
  | 'number_line'
  | 'fraction_bars';

export const INTERACTION_TYPES: InteractionType[] = ['multiple_choice', 'numeric', 'picture_choice', 'drag_drop', 'match', 'build', 'number_line', 'fraction_bars'];

export interface Option { id: string; text: string; /** Picture choice: a small SVG, shown as an image only. */ image_svg?: string; alt?: string }

interface Base {
  stem: string;
  read_aloud?: string;
  solution: string[];
  skills?: string[];
  /** Keyed by option id (choice types) or by a response key such as "reversed". */
  misconceptions?: Record<string, string>;
}

export type QuestionBody = Base & (
  | { interaction: 'multiple_choice'; options: Option[]; correct: string }
  | { interaction: 'numeric'; answer: string | number; tolerance?: number }
  | { interaction: 'picture_choice'; options: Option[]; correct: string | string[] }
  | { interaction: 'drag_drop'; mode: 'order'; items: Option[]; correct_order: string[] }
  | { interaction: 'drag_drop'; mode: 'sort'; items: Option[]; buckets: { id: string; label: string }[]; correct: Record<string, string> }
  | { interaction: 'match'; left: Option[]; right: Option[]; pairs: Record<string, string> }
  | { interaction: 'build'; parts: Option[]; answer: string[]; accept?: string[][] }
  | { interaction: 'number_line'; min: number; max: number; step: number; answer: number; tolerance?: number }
  | { interaction: 'fraction_bars'; denominator: number; answer: { numerator: number; denominator: number } }
);

/** What each renderer sends back. */
export type Response =
  | { choice: string }
  | { choices: string[] }
  | { value: string | number }
  | { order: string[] }
  | { placement: Record<string, string> }
  | { pairs: Record<string, string> }
  | { parts: string[] }
  | { position: number }
  | { shaded: number };

export interface Mark {
  correct: boolean;
  /** 0–1: share of the answer that was right (for sorting, matching and building). */
  partial: number;
  misconception?: string;
}

/**
 * The question without its answer, solution or misconceptions (for previews).
 * The server prepares what learners see, including shuffling order and match items.
 */
export function forLearner(body: QuestionBody): Record<string, unknown> {
  const { solution: _s, misconceptions: _m, skills: _k, ...rest } = body as QuestionBody & Record<string, unknown>;
  const hidden = ['correct', 'answer', 'correct_order', 'pairs', 'accept', 'tolerance', 'check_expression'];
  const out: Record<string, unknown> = {};
  for (const [k, v] of Object.entries(rest)) if (!hidden.includes(k)) out[k] = v;
  return out;
}

export function mark(body: QuestionBody, response: Response | null | undefined): Mark {
  const wrong = (misconception?: string): Mark => ({ correct: false, partial: 0, ...(misconception ? { misconception } : {}) });
  if (!response) return wrong();
  const m = body.misconceptions ?? {};

  switch (body.interaction) {
    case 'multiple_choice': {
      const choice = 'choice' in response ? response.choice : undefined;
      return choice === body.correct ? { correct: true, partial: 1 } : wrong(choice !== undefined ? m[choice] : undefined);
    }
    case 'picture_choice': {
      const want = Array.isArray(body.correct) ? [...body.correct].sort() : [body.correct];
      const got = 'choices' in response ? [...new Set(response.choices)].sort() : 'choice' in response ? [response.choice] : [];
      if (same(want, got)) return { correct: true, partial: 1 };
      const right = got.filter((g) => want.includes(g)).length;
      const extra = got.length - right;
      const firstWrong = got.find((g) => !want.includes(g));
      return { correct: false, partial: Math.max(0, (right - extra) / want.length), ...(firstWrong && m[firstWrong] ? { misconception: m[firstWrong] } : {}) };
    }
    case 'numeric': {
      const value = 'value' in response ? response.value : undefined;
      if (value === undefined || value === '') return wrong();
      const given = parseNumber(value);
      const key = parseNumber(body.answer);
      if (given !== null && key !== null) return near(given, key, body.tolerance ?? 0) ? { correct: true, partial: 1 } : wrong(m.numeric);
      return String(value).trim().toLowerCase() === String(body.answer).trim().toLowerCase() ? { correct: true, partial: 1 } : wrong();
    }
    case 'drag_drop': {
      if (body.mode === 'order') {
        const order = 'order' in response ? response.order : [];
        if (same(order, body.correct_order)) return { correct: true, partial: 1 };
        if (same(order, [...body.correct_order].reverse()) && m.reversed) return { correct: false, partial: 0, misconception: m.reversed };
        const inPlace = body.correct_order.filter((id, i) => order[i] === id).length;
        return { correct: false, partial: inPlace / body.correct_order.length };
      }
      const placement = 'placement' in response ? response.placement : {};
      const ids = Object.keys(body.correct);
      const right = ids.filter((id) => placement[id] === body.correct[id]).length;
      return right === ids.length ? { correct: true, partial: 1 } : { correct: false, partial: right / ids.length };
    }
    case 'match': {
      const pairs = 'pairs' in response ? response.pairs : {};
      const ids = Object.keys(body.pairs);
      const right = ids.filter((id) => pairs[id] === body.pairs[id]).length;
      return right === ids.length ? { correct: true, partial: 1 } : { correct: false, partial: right / ids.length };
    }
    case 'build': {
      const parts = 'parts' in response ? response.parts : [];
      const accepted = [body.answer, ...(body.accept ?? [])];
      if (accepted.some((a) => same(a, parts))) return { correct: true, partial: 1 };
      const text = (ids: string[]) => ids.map((id) => body.parts.find((p) => p.id === id)?.text ?? '').join('');
      // Two parts with the same text are interchangeable.
      if (accepted.some((a) => text(a) === text(parts))) return { correct: true, partial: 1 };
      const inPlace = body.answer.filter((id, i) => parts[i] === id).length;
      return { correct: false, partial: inPlace / body.answer.length };
    }
    case 'number_line': {
      const position = 'position' in response ? Number(response.position) : NaN;
      if (!Number.isFinite(position)) return wrong();
      return near(position, body.answer, body.tolerance ?? body.step / 2) ? { correct: true, partial: 1 } : wrong(m.number_line);
    }
    case 'fraction_bars': {
      const shaded = 'shaded' in response ? Number(response.shaded) : NaN;
      if (!Number.isFinite(shaded)) return wrong();
      // Equivalent fractions count: 2/4 shades the same as 1/2.
      const want = body.answer.numerator / body.answer.denominator;
      const got = shaded / body.denominator;
      if (near(got, want, 1e-9)) return { correct: true, partial: 1 };
      // Shading the part that should stay empty is a common mix-up.
      return wrong(near(got, 1 - want, 1e-9) ? m.complement : m.fraction);
    }
  }
}

/** Reads "3/4", "1 1/2", "0,75", "75%", "R12.50", "12 cm" as a number (same rules as the server). */
export function parseNumber(value: string | number): number | null {
  if (typeof value === 'number') return Number.isFinite(value) ? value : null;
  const a = value.trim().replace(/\s*(cm|mm|km|m|kg|g|ml|l|°|degrees)$/i, '').trim().replace(/^R\s*/, '').replace(',', '.');
  if (/^-?\d+(\.\d+)?$/.test(a)) return Number(a);
  const pct = a.match(/^(-?\d+(?:\.\d+)?)\s*%$/);
  if (pct) return Number(pct[1]) / 100;
  const frac = a.match(/^(-?)(?:(\d+)\s+)?(\d+)\s*\/\s*(\d+)$/);
  if (frac && Number(frac[4]) !== 0) {
    const v = Number(frac[2] ?? 0) + Number(frac[3]) / Number(frac[4]);
    return frac[1] === '-' ? -v : v;
  }
  return null;
}

function near(a: number, b: number, tolerance: number): boolean {
  return Math.abs(a - b) <= Math.max(tolerance, 1e-9 * Math.max(1, Math.abs(a), Math.abs(b)));
}

/** Same items in the same order. */
function same(a: string[], b: string[]): boolean {
  return a.length === b.length && a.every((v, i) => v === b[i]);
}

/** A question as the server sends it to a learner (no answers). Renderers on web and app take this. */
export interface LearnerQuestion {
  uuid: string;
  stem: string;
  interaction: InteractionType;
  read_aloud?: string;
  options?: Option[];
  /** Picture choice with more than one right answer. */
  multiple?: boolean;
  mode?: 'order' | 'sort';
  items?: Option[];
  buckets?: { id: string; label: string }[];
  left?: Option[];
  right?: Option[];
  parts?: Option[];
  min?: number;
  max?: number;
  step?: number;
  denominator?: number;
}

/** Marks on a number line from min to max. */
export function numberLineMarks(min: number, max: number, step: number): number[] {
  const marks: number[] = [];
  const n = Math.round((max - min) / step);
  for (let i = 0; i <= n && i <= 40; i++) marks.push(Math.round((min + i * step) * 1e9) / 1e9);
  return marks;
}

/** A short label for a mark: whole numbers as is, others as decimals (or quarters as fractions). */
export function markLabel(value: number): string {
  if (Number.isInteger(value)) return String(value);
  const quarters: Record<string, string> = { '0.25': '¼', '0.5': '½', '0.75': '¾' };
  const whole = Math.trunc(value);
  const frac = (Math.round((value - whole) * 100) / 100).toString();
  if (quarters[frac]) return whole === 0 ? quarters[frac]! : `${whole}${quarters[frac]}`;
  return String(Math.round(value * 100) / 100);
}

/**
 * The coach's difficulty ladder (Sprint 4A, S4-5), shared with the app's
 * offline coach; the server applies the same rule (App\Domain\Coach\CoachEngine).
 * Two right in a row → one step harder (max 5); two wrong in a row → one
 * step easier and offer help; otherwise stay.
 */
export interface Ladder { difficulty: number; right: number; wrong: number }

export function climb(ladder: Ladder, correct: boolean): Ladder & { offerHelp: boolean } {
  if (correct) {
    const right = ladder.right + 1;
    return right >= 2 ? { difficulty: Math.min(5, ladder.difficulty + 1), right: 0, wrong: 0, offerHelp: false } : { ...ladder, right, wrong: 0, offerHelp: false };
  }
  const wrong = ladder.wrong + 1;
  return wrong >= 2 ? { difficulty: Math.max(1, ladder.difficulty - 1), right: 0, wrong: 0, offerHelp: true } : { ...ladder, wrong, right: 0, offerHelp: false };
}
