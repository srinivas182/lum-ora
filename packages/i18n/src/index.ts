import { en, type Strings } from './en';
import { zu } from './zu';

export { en, zu };
export type { Strings };

/** UI languages available now. Mirrors config('lumora.ui_locales'). */
export const uiLocales = ['en', 'zu'] as const;
export type UiLocale = (typeof uiLocales)[number];

/**
 * App strings. English is complete; isiZulu keys are scaffolded and
 * filled by Lumora's language reviewers (full isiZulu UI at launch).
 * Missing isiZulu strings fall back to English.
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
