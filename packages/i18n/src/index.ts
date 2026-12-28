import { en, type Strings } from './en';
import { zu } from './zu';

export { en, zu };
export type { Strings };

/** UI languages available now. Mirrors config('lumora.ui_locales'). */
export const uiLocales = ['en', 'zu'] as const;
export type UiLocale = (typeof uiLocales)[number];

/**
 * App strings. English and isiZulu are complete for these keys (isiZulu is
 * AI-generated with automatic checks, Sprint 6B). Missing strings fall back
 * to English.
 */
const dictionaries: Record<string, Partial<Strings>> = { en, zu };

export type StringKey = keyof Strings;

export function translate(locale: string, key: StringKey, vars: Record<string, string | number> = {}): string {
  const text = dictionaries[locale]?.[key] ?? en[key];
  return text.replace(/\{(\w+)\}/g, (_, name: string) => String(vars[name] ?? ''));
}

/** Keys still waiting for an isiZulu translation (shown in development and reported to HQ later). */
export function missingTranslations(locale: string): StringKey[] {
  const dict = dictionaries[locale] ?? {};
  return (Object.keys(en) as StringKey[]).filter((k) => !(k in dict));
}

/** Sprint 24A (S24-4): a problem in a translated catalogue. */
export interface QaIssue { key: string; problem: 'empty' | 'placeholders' | 'unknown_key' | 'markup' }

const vars = (t: string) => [...t.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',');
const tags = (t: string) => [...t.matchAll(/<\/?(\w+)/g)].map((m) => m[1]).sort().join(',');

/**
 * Localisation QA (S24-4): every translated string must keep English's
 * placeholders and markup, must not be empty, and must translate a real key.
 * Runs in CI for the bundled catalogues and on translators' CSV imports.
 */
export function qaIssues(catalogue: Record<string, string>): QaIssue[] {
  const out: QaIssue[] = [];
  for (const [key, text] of Object.entries(catalogue)) {
    const source = (en as Record<string, string>)[key];
    if (source === undefined) out.push({ key, problem: 'unknown_key' });
    else if (text.trim() === '') out.push({ key, problem: 'empty' });
    else if (vars(text) !== vars(source)) out.push({ key, problem: 'placeholders' });
    else if (tags(text) !== tags(source)) out.push({ key, problem: 'markup' });
  }
  return out;
}

/** The English catalogue (and a translation, if any) as CSV for translators: key,english,translation. */
export function toCsv(locale: string): string {
  const dict = (dictionaries[locale] ?? {}) as Record<string, string>;
  const cell = (v: string) => `"${v.replace(/"/g, '""')}"`;
  return ['key,english,translation', ...(Object.keys(en) as StringKey[]).map((k) => [k, en[k], dict[k] ?? ''].map(cell).join(','))].join('\n');
}

/** Reads a translator's CSV back (key,english,translation); blank translations are skipped. */
export function fromCsv(csv: string): Record<string, string> {
  const rows: string[][] = [];
  let row: string[] = [];
  let cell = '';
  let quoted = false;
  for (let i = 0; i < csv.length; i++) {
    const ch = csv[i]!;
    if (quoted) {
      if (ch === '"' && csv[i + 1] === '"') { cell += '"'; i++; } else if (ch === '"') quoted = false; else cell += ch;
    } else if (ch === '"') quoted = true;
    else if (ch === ',') { row.push(cell); cell = ''; } else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && csv[i + 1] === '\n') i++;
      row.push(cell); rows.push(row); row = []; cell = '';
    } else cell += ch;
  }
  if (cell !== '' || row.length > 0) { row.push(cell); rows.push(row); }
  const out: Record<string, string> = {};
  for (const r of rows.slice(1)) if (r[0] && (r[2] ?? '').trim() !== '') out[r[0]] = r[2]!;
  return out;
}
