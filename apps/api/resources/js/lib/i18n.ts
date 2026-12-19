import { translate, type StringKey } from '@lumora/i18n';
import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

/** t('key', { name }) in the signed-in account's language, the same dictionary as the apps (Sprint 7C). */
export function useT() {
    const locale = (usePage().props as { auth?: { locale?: string } | null }).auth?.locale ?? 'en';
    return useCallback((key: StringKey, vars?: Record<string, string | number>) => translate(locale, key, vars), [locale]);
}

export function useLocale(): string {
    return (usePage().props as { auth?: { locale?: string } | null }).auth?.locale ?? 'en';
}
