import { translate, type StringKey } from '@lumora/i18n';
import { useCallback } from 'react';
import { useSession } from '@/session/session';

/** t('key', { name }) in the signed-in account's language (English until isiZulu is reviewed). */
export function useT() {
  const { account } = useSession();
  const locale = account?.locale ?? 'en';
  return useCallback((key: StringKey, vars?: Record<string, string | number>) => translate(locale, key, vars), [locale]);
}

export { setLocale, tr } from './tr';
