import { useCallback } from 'react';
import { useSession } from '@/session/session';
import { translate, type StringKey } from './index';

/** t('key', { name }) in the signed-in account's language (English until isiZulu is reviewed). */
export function useT() {
  const { account } = useSession();
  const locale = account?.locale ?? 'en';
  return useCallback((key: StringKey, vars?: Record<string, string | number>) => translate(locale, key, vars), [locale]);
}
