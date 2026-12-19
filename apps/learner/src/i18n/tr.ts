import { translate, type StringKey } from '@lumora/i18n';

let current = 'en';

/** Set by the session when the account loads (Sprint 7E). */
export function setLocale(locale: string | null | undefined): void {
  current = locale ?? 'en';
}

/** Translate outside React hooks, in the signed-in account's language (same dictionary as the website). */
export function tr(key: StringKey, vars?: Record<string, string | number>): string {
  return translate(current, key, vars);
}

/** The current language code, e.g. for dates. */
export function currentLocale(): string {
  return current;
}
