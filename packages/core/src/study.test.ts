import { describe, expect, it } from 'vitest';
import { requirementText, shortDate } from './study';

describe('study helpers', () => {
  it('joins "one of" options', () => {
    expect(requirementText([{ code: 'MATH', name: 'Mathematics', min_level: 5 }, { code: 'TECH_MATH', name: 'Technical Mathematics', min_level: 5 }], (n) => `level ${n}`, ' or '))
      .toBe('Mathematics level 5 or Technical Mathematics level 5');
  });
  it('formats dates', () => {
    expect(shortDate('2026-12-21')).toBe('21 Dec 2026');
    expect(shortDate(null)).toBe('');
  });
});
