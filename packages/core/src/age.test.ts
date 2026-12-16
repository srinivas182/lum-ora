import { describe, expect, it } from 'vitest';
import { ageOn, worldForAge, worldForBirthDate } from './index';

describe('age worlds', () => {
  it.each([
    [1, 'little'], [7, 'little'], [8, 'rising'], [13, 'rising'], [14, 'future'], [18, 'future'], [19, 'future'],
  ] as const)('age %i is in %s', (age, world) => {
    expect(worldForAge(age)).toBe(world);
  });

  it('switches world exactly on the 8th birthday', () => {
    const dob = new Date(2018, 5, 10);
    expect(worldForBirthDate(dob, new Date(2026, 5, 9))).toBe('little');
    expect(worldForBirthDate(dob, new Date(2026, 5, 10))).toBe('rising');
  });

  it('switches world exactly on the 14th birthday', () => {
    const dob = new Date(2012, 0, 31);
    expect(ageOn(dob, new Date(2026, 0, 30))).toBe(13);
    expect(worldForBirthDate(dob, new Date(2026, 0, 31))).toBe('future');
  });
});

import { dateOfBirthProblem, nextWorldSwitch, parseDate } from './index';

describe('dates of birth', () => {
  const today = new Date(2026, 11, 16);

  it('accepts ages 1 to 18 only', () => {
    expect(dateOfBirthProblem('2020-03-01', today)).toBeNull();
    expect(dateOfBirthProblem('2026-06-01', today)).toMatch(/aged 1 to 18/);
    expect(dateOfBirthProblem('2007-01-01', today)).toMatch(/aged 1 to 18/);
    expect(dateOfBirthProblem('2027-01-01', today)).toMatch(/valid/);
    expect(dateOfBirthProblem('2020-02-31', today)).toMatch(/valid/);
  });

  it('parses dates without time-zone shifts', () => {
    expect(parseDate('2015-06-10')?.getDate()).toBe(10);
    expect(parseDate('nope')).toBeNull();
  });

  it('finds the next world switch', () => {
    expect(nextWorldSwitch(new Date(2020, 0, 5), today)).toEqual(new Date(2028, 0, 5));
    expect(nextWorldSwitch(new Date(2015, 0, 5), today)).toEqual(new Date(2029, 0, 5));
    expect(nextWorldSwitch(new Date(2010, 0, 5), today)).toBeNull();
  });
});
