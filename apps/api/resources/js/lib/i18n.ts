import { usePage } from '@inertiajs/react';
import { translate, type StringKey } from '@lumora/i18n';
import { useCallback } from 'react';

/**
 * The signed-in account's language (Sprint 7C/7E). `app.tsx` keeps it in step
 * with every Inertia page, so `tr()` works anywhere without a hook.
 */
let current = 'en';

export function setLocale(locale: string | null | undefined): void {
    current = locale ?? 'en';
}

/** Translate outside React hooks (shared dictionary with the apps). */
export function tr(key: StringKey, vars?: Record<string, string | number>): string {
    return translate(current, key, vars);
}

/** t('key', { name }) in the signed-in account's language. */
export function useT() {
    const locale = useLocale();
    return useCallback((key: StringKey, vars?: Record<string, string | number>) => translate(locale, key, vars), [locale]);
}

export function useLocale(): string {
    return (usePage().props as { auth?: { locale?: string } | null }).auth?.locale ?? 'en';
}

/** The current language code, e.g. for dates. */
export function currentLocale(): string {
    return current;
}
