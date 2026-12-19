import { describe, expect, it } from 'vitest';
import { en, missingTranslations, translate, zu } from './index';

describe('translate', () => {
  it('fills in variables', () => {
    expect(translate('en', 'home.little.lumi', { name: 'Lwazi' })).toBe('Hi Lwazi! Tap a picture to play.');
  });

  it('uses isiZulu and falls back to English for languages not yet added', () => {
    expect(translate('zu', 'common.continue')).toBe('Qhubeka');
    expect(translate('zu', 'home.little.lumi', { name: 'Lwazi' })).toBe('Sawubona Lwazi! Thepha isithombe ukuze udlale.');
    expect(translate('xh', 'who.title')).toBe(en['who.title']);
  });

  it('covers every isiZulu string, with the same placeholders as English', () => {
    expect(missingTranslations('zu')).toEqual([]);
    expect(missingTranslations('xh')).toContain('who.title');
    for (const key of Object.keys(en) as (keyof typeof en)[]) {
      const vars = (t: string) => [...t.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort();
      expect(vars(zu[key] ?? ''), key).toEqual(vars(en[key]));
    }
  });
});
