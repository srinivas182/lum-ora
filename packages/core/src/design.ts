/**
 * Design canvas (Sprint 19B, S19-2): the design data and the design-principle
 * checks, shared by the browser, the app and the API
 * (app/Domain/Workbench/DesignEngine.php). Both pass design.fixtures.json.
 *
 * Checks are principles that can be marked fairly:
 * - inside: everything stays on the artboard;
 * - contrast: text against what is behind it ≥ 4.5:1 (≥ 3:1 for large text, WCAG AA);
 * - hierarchy: the headline is at least twice the size of the body text;
 * - roles: required parts are there (headline, body, call to action, logo);
 * - colours: at most N colours;
 * - aligned: at least N elements share a left edge or a centre line.
 */

export type DesignRole = 'headline' | 'body' | 'cta' | 'logo' | null;
export interface DesignElement {
  id: string;
  type: 'rect' | 'ellipse' | 'text' | 'icon';
  x: number; y: number; w: number; h: number;
  fill: string;
  text?: string;
  size?: number;
  bold?: boolean;
  align?: 'left' | 'center';
  icon?: string;
  role?: DesignRole;
}
export interface DesignDoc { background: string; elements: DesignElement[] }
export interface DesignScene { artboard: { w: number; h: number; label: string }; palette?: string[] }
export type DesignTest =
  | { key: 'inside' }
  | { key: 'contrast' }
  | { key: 'hierarchy' }
  | { key: 'roles'; roles: Exclude<DesignRole, null>[] }
  | { key: 'colours'; max: number }
  | { key: 'aligned'; min: number };
export interface DesignCheck { key: string; passed: boolean; message: string; ids?: string[] }
export interface DesignResult { passed: boolean; checks: DesignCheck[]; stats: { elements: number; colours: number; worst_contrast: number | null } }

export const DESIGN_LIMITS = { elements: 40, text: 200 };

const hex = (c: string): [number, number, number] | null => {
  const m = /^#?([0-9a-f]{6})$/i.exec(c.trim());
  if (!m || !m[1]) return null;
  const n = parseInt(m[1], 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
};
const lum = (c: string): number => {
  const rgb = hex(c) ?? [0, 0, 0];
  const [r, g, b] = rgb.map((v) => { const s = v / 255; return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4; }) as [number, number, number];
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

/** WCAG contrast ratio, rounded to 2 decimals. */
export function contrast(a: string, b: string): number {
  const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p) as [number, number];
  return Math.round(((x + 0.05) / (y + 0.05)) * 100) / 100;
}

/** The colour behind a text element: the topmost shape below it covering its centre, else the background. */
export function behind(doc: DesignDoc, index: number): string {
  const el = doc.elements[index];
  if (!el) return doc.background;
  const cx = el.x + el.w / 2;
  const cy = el.y + el.h / 2;
  for (let i = index - 1; i >= 0; i--) {
    const s = doc.elements[i];
    if (!s || (s.type !== 'rect' && s.type !== 'ellipse')) continue;
    if (s.type === 'rect' && cx >= s.x && cx <= s.x + s.w && cy >= s.y && cy <= s.y + s.h) return s.fill;
    if (s.type === 'ellipse') {
      const rx = s.w / 2; const ry = s.h / 2;
      if (rx > 0 && ry > 0 && ((cx - s.x - rx) / rx) ** 2 + ((cy - s.y - ry) / ry) ** 2 <= 1) return s.fill;
    }
  }
  return doc.background;
}

const norm = (c: string) => (hex(c) ? `#${c.trim().replace('#', '').toLowerCase()}` : c.trim().toLowerCase());

export function checkDesign(scene: DesignScene, doc: DesignDoc, tests: DesignTest[]): DesignResult {
  const els = doc.elements.slice(0, DESIGN_LIMITS.elements);
  const { w: W, h: H } = scene.artboard;
  const texts = els.map((e, i) => ({ e, i })).filter(({ e }) => e.type === 'text' && (e.text ?? '').trim() !== '');
  const colours = new Set([norm(doc.background), ...els.map((e) => norm(e.fill))]);
  let worst: number | null = null;
  const checks: DesignCheck[] = [];
  for (const t of tests) {
    switch (t.key) {
      case 'inside': {
        const out = els.filter((e) => e.x < 0 || e.y < 0 || e.x + e.w > W || e.y + e.h > H).map((e) => e.id);
        checks.push({ key: 'inside', passed: out.length === 0, message: out.length === 0 ? 'Everything is on the artboard.' : `${out.length} part(s) hang off the edge. Pull them back in.`, ids: out });
        break;
      }
      case 'contrast': {
        const bad: string[] = [];
        let low: number | null = null;
        for (const { e, i } of texts) {
          const ratio = contrast(e.fill, behind({ background: doc.background, elements: els }, i));
          const large = (e.size ?? 16) >= 24 || ((e.size ?? 16) >= 19 && !!e.bold);
          if (ratio < (large ? 3 : 4.5)) bad.push(e.id);
          low = low === null ? ratio : Math.min(low, ratio);
        }
        worst = low;
        checks.push({ key: 'contrast', passed: bad.length === 0 && texts.length > 0, message: texts.length === 0 ? 'Add some text first.' : bad.length === 0 ? `Easy to read: the lowest contrast is ${low}:1.` : `Hard to read: contrast ${low}:1. Text needs 4.5:1 (3:1 when large). Darken the text or lighten what is behind it.`, ids: bad });
        break;
      }
      case 'hierarchy': {
        const head = Math.max(0, ...texts.filter(({ e }) => e.role === 'headline').map(({ e }) => e.size ?? 16));
        const body = Math.max(0, ...texts.filter(({ e }) => e.role !== 'headline').map(({ e }) => e.size ?? 16));
        const ok = head > 0 && body > 0 && head >= body * 2;
        checks.push({ key: 'hierarchy', passed: ok, message: head === 0 ? 'Mark one text as the headline.' : ok ? 'Clear hierarchy: the headline stands out.' : `Make the headline at least twice the other text (${head} vs ${body}).` });
        break;
      }
      case 'roles': {
        const missing = t.roles.filter((r) => !els.some((e) => e.role === r && (e.type !== 'text' || (e.text ?? '').trim() !== '')));
        const word = { headline: 'a headline', body: 'body text', cta: 'a call to action', logo: 'a logo' };
        checks.push({ key: 'roles', passed: missing.length === 0, message: missing.length === 0 ? 'All the parts are there.' : `Add ${missing.map((r) => word[r]).join(' and ')}.` });
        break;
      }
      case 'colours': {
        checks.push({ key: 'colours', passed: colours.size <= t.max, message: colours.size <= t.max ? `${colours.size} colours: a tidy palette.` : `${colours.size} colours. Use ${t.max} or fewer.` });
        break;
      }
      case 'aligned': {
        const groups = new Map<string, number>();
        for (const e of els) {
          const left = `l${Math.round(e.x / 4)}`;
          const centre = `c${Math.round((e.x + e.w / 2) / 4)}`;
          groups.set(left, (groups.get(left) ?? 0) + 1);
          groups.set(centre, (groups.get(centre) ?? 0) + 1);
        }
        const best = Math.max(0, ...groups.values());
        checks.push({ key: 'aligned', passed: best >= t.min, message: best >= t.min ? `${best} parts line up.` : `Line up at least ${t.min} parts on the same left edge or centre.` });
        break;
      }
    }
  }
  return { passed: checks.every((c) => c.passed), checks, stats: { elements: els.length, colours: colours.size, worst_contrast: worst } };
}

/** Splits text into lines that fit a width (approximate glyph width 0.55 × size), for SVG on web and app. */
export function wrapText(text: string, size: number, width: number): string[] {
  const max = Math.max(1, Math.floor(width / (size * 0.55)));
  const out: string[] = [];
  for (const para of text.split('\n')) {
    let line = '';
    for (const word of para.split(/\s+/).filter(Boolean)) {
      const next = line ? `${line} ${word}` : word;
      if (next.length > max && line) { out.push(line); line = word; } else line = next;
    }
    out.push(line);
  }
  return out;
}

/** Ready-made colours for the canvas (all pass contrast in useful pairs). */
export const DESIGN_SWATCHES = ['#17202d', '#475467', '#ffffff', '#f8fafc', '#f4b740', '#fde68a', '#e4572e', '#b42318', '#2e86ab', '#175cd3', '#3bb273', '#1b4332'];
export const DESIGN_ICONS = ['⭐', '♻️', '📚', '🎵', '⚽', '🌱', '💡', '🤖', '❤️', '📍'];
