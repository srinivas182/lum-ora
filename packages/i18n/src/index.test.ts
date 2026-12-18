import { describe, expect, it } from 'vitest';
import { en, missingTranslations, translate } from './index';

describe('translate', () => {
  it('fills in variables', () => {
    expect(translate('en', 'home.little.lumi', { name: 'Lwazi' })).toBe('Hi Lwazi! Tap a picture to play.');
  });

  it('uses isiZulu where reviewed and falls back to English', () => {
    expect(translate('zu', 'common.continue')).toBe('Qhubeka');
    expect(translate('zu', 'who.title')).toBe(en['who.title']);
    expect(translate('xh', 'common.back')).toBe('Back');
  });

  it('lists isiZulu strings still waiting for the reviewer', () => {
    expect(missingTranslations('zu')).toContain('who.title');
    expect(missingTranslations('zu')).not.toContain('common.continue');
  });
});
