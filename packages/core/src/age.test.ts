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
