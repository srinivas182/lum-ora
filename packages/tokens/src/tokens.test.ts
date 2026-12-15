import { describe, expect, it } from 'vitest';
import { contrastRatio, masteryLevels, worldCssVariables, worldKeys, worlds, worldsStylesheet } from './index';

describe('age worlds', () => {
  it('covers ages 1 to 18 with no gaps or overlaps', () => {
    const bands = worldKeys.map((k) => worlds[k].ages);
    expect(bands[0]!.from).toBe(1);
    expect(bands[bands.length - 1]!.to).toBe(18);
    for (let i = 1; i < bands.length; i++) expect(bands[i]!.from).toBe(bands[i - 1]!.to + 1);
  });

  it('keeps Rising Builders as a light theme (prospect feedback: no dark mode)', () => {
    expect(worlds.rising.name).toBe('Sunrise Trail');
    expect(contrastRatio(worlds.rising.colors.background, '#FFFFFF')).toBeLessThan(1.2);
  });

  it.each(worldKeys)('%s meets WCAG AA for text pairs', (key) => {
    const c = worlds[key].colors;
    expect(contrastRatio(c.text, c.background)).toBeGreaterThanOrEqual(4.5);
    expect(contrastRatio(c.text, c.surface)).toBeGreaterThanOrEqual(4.5);
    expect(contrastRatio(c.textMuted, c.surface)).toBeGreaterThanOrEqual(4.5);
    expect(contrastRatio(c.accentText, c.surface)).toBeGreaterThanOrEqual(4.5);
    expect(contrastRatio(c.onPrimary, c.primary)).toBeGreaterThanOrEqual(4.5);
  });

  it.each(worldKeys)('%s mastery chips are readable', (key) => {
    for (const level of masteryLevels) {
      const m = worlds[key].mastery[level];
      expect(contrastRatio(m.text, m.background)).toBeGreaterThanOrEqual(4.5);
    }
  });

  it('gives younger learners bigger touch targets', () => {
    expect(worlds.little.touchTarget).toBeGreaterThan(worlds.rising.touchTarget);
    expect(worlds.rising.touchTarget).toBeGreaterThan(worlds.future.touchTarget);
    expect(worlds.future.touchTarget).toBeGreaterThanOrEqual(44);
  });
});

describe('css output', () => {
  it('emits kebab-case variables per world', () => {
    const v = worldCssVariables('rising');
    expect(v['--lm-accent-text']).toBe('#B23A1E');
    expect(worldsStylesheet()).toContain('[data-world="future"]');
  });
});
