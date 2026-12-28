import { describe, expect, it } from 'vitest';
import { en, fromCsv, missingTranslations, qaIssues, toCsv, translate, zu } from './index';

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

describe('localisation QA (Sprint 24A)', () => {
  it('passes the bundled isiZulu catalogue', () => {
    expect(qaIssues(zu as Record<string, string>)).toEqual([]);
  });

  it('catches a missing or extra placeholder, an empty string, lost markup and an unknown key', () => {
    const issues = qaIssues({ 'home.little.lumi': 'Dumela! Tobetsa setshwantsho.', 'common.continue': ' ', 'talk.sponsor': 'E tlisitswe ke {name} {who}', 'not.a.key': 'x' });
    expect(issues).toEqual([
      { key: 'home.little.lumi', problem: 'placeholders' },
      { key: 'common.continue', problem: 'empty' },
      { key: 'talk.sponsor', problem: 'placeholders' },
      { key: 'not.a.key', problem: 'unknown_key' },
    ]);
  });

  it('round-trips the catalogue through CSV for translators', () => {
    const csv = toCsv('zu');
    expect(csv.split('\n')[0]).toBe('key,english,translation');
    const back = fromCsv(csv);
    expect(back['common.continue']).toBe('Qhubeka');
    expect(back['home.little.lumi']).toBe(zu['home.little.lumi']);
    expect(fromCsv('key,english,translation\n"talk.sponsor","Brought to you by {name}","E tlisitswe ke {name}"\n"common.continue","Continue",""')).toEqual({ 'talk.sponsor': 'E tlisitswe ke {name}' });
  });
});
