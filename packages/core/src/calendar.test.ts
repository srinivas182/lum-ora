import { describe, expect, it } from 'vitest';
import { monthGrid, shiftMonth, todayInSouthAfrica, weekDates, weekSummary } from './calendar';

const week = (days: string[], goal = 3, mastered: string[] = []) => ({ goal, days, met: days.length >= goal, mastered });

describe('weekSummary', () => {
  it('is kind at zero and never mentions missing days', () => {
    expect(weekSummary(week([]), 'rising')).toBe('A new week: your goal is 3 learning days.');
    expect(weekSummary(week([]), 'little')).toBe('Let’s play and learn this week!');
    for (const w of ['little', 'rising', 'future'] as const) expect(weekSummary(week(['2027-03-08']), w)).not.toMatch(/miss|streak|lost/i);
  });
  it('counts days against the goal and names mastered topics', () => {
    expect(weekSummary(week(['a', 'b']), 'future')).toBe('2 learning days this week of your 3.');
    expect(weekSummary(week(['a', 'b', 'c'], 3, ['Fractions']), 'rising')).toBe('3 learning days this week. Goal reached! You mastered Fractions.');
    expect(weekSummary(week(['a'], 3, ['Time', 'Data']), 'little')).toBe('You learned on 1 day this week! You mastered Time and Data.');
  });
});

describe('dates', () => {
  it('builds Monday-first weeks and months', () => {
    expect(weekDates('2027-03-10')[0]).toBe('2027-03-08');
    expect(weekDates('2027-03-14')[6]).toBe('2027-03-14');
    const grid = monthGrid('2027-03'); // 1 March 2027 is a Monday
    expect(grid[0]![0]).toBe('2027-03-01');
    expect(grid.flat().filter(Boolean)).toHaveLength(31);
    expect(monthGrid('2027-02')[0]!.slice(0, 1)).toEqual(['2027-02-01']);
    expect(monthGrid('2026-12')[0]!.slice(0, 2)).toEqual([null, '2026-12-01']);
  });
  it('moves months and finds the South African date', () => {
    expect(shiftMonth('2027-01', -1)).toBe('2026-12');
    expect(shiftMonth('2026-12', 1)).toBe('2027-01');
    expect(todayInSouthAfrica(new Date('2027-03-09T23:30:00Z'))).toBe('2027-03-10');
  });
});

describe('weekSummary in isiZulu (Sprint 7E)', () => {
  it('says the same things kindly in isiZulu', () => {
    const week = { days: ['2027-03-08', '2027-03-09', '2027-03-10'], goal: 3, met: true, mastered: ['Fractions'] } as never;
    expect(weekSummary(week, 'rising', 'zu')).toBe('Izinsuku ezingu-3 zokufunda kuleli sonto. Umgomo ufinyelelwe! Usuyazi kahle: Fractions.');
    expect(weekSummary({ days: [], goal: 1, met: false, mastered: [] } as never, 'little', 'zu')).toBe('Masidlale futhi sifunde kuleli sonto!');
    expect(weekSummary(week, 'rising')).toBe('3 learning days this week. Goal reached! You mastered Fractions.');
  });
});

