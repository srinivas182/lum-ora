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

describe('nscLevel', () => {
  it('uses the national bands', async () => {
    const { nscLevel } = await import('./study');
    expect([100, 80, 79, 70, 60, 50, 40, 30, 29, 0].map(nscLevel)).toEqual([7, 7, 6, 6, 5, 4, 3, 2, 1, 1]);
  });
});

describe('lesson time helpers', () => {
  it('formats in SAST and rands', async () => {
    const { lessonTime, sastDay, rands } = await import('./study');
    expect(lessonTime('2027-02-04T16:00:00+02:00')).toBe('Thu 4 Feb, 16:00');
    expect(lessonTime('2027-02-04T22:30:00Z')).toBe('Fri 5 Feb, 00:30');
    expect(sastDay('2027-02-04T16:00:00+02:00')).toBe('Thu 4 Feb');
    expect(rands(30000)).toBe('300');
    expect(rands(15050)).toBe('150.50');
  });
});
