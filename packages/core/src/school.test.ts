import { describe, expect, it } from 'vitest';
import { isClassCode, normaliseClassCode } from './school';

describe('class codes', () => {
  it('normalises what families type', () => {
    expect(normaliseClassCode(' ab3-k7 q ')).toBe('AB3K7Q');
    expect(normaliseClassCode('abcdefgh')).toBe('ABCDEF');
  });
  it('accepts only complete codes from the readable alphabet', () => {
    expect(isClassCode('ab3k7q')).toBe(true);
    expect(isClassCode('AB3K7')).toBe(false);
    expect(isClassCode('AB0K7Q')).toBe(false); // 0 is never used
    expect(isClassCode('ABIK7Q')).toBe(false); // nor I
  });
});
