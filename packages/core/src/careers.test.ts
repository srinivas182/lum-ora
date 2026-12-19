import { describe, expect, it } from 'vitest';
import { careerSpeech, nqfLabel, whyLines } from './careers';

const t = (key: string, p: Record<string, string | number> = {}) => `${key}:${Object.values(p).join('|')}`;

describe('careers', () => {
  it('words Why this? from the areas and the brightest area', () => {
    expect(whyLines({ areas: [{ name: 'Making' }, { name: 'Thinking' }], brightest: 'Making', notes: ['x'] }, t)).toEqual(['careers.why.brightest:Making', 'careers.why.also:Thinking']);
    expect(whyLines({ areas: [{ name: 'Making' }], brightest: 'Making', notes: [] }, t)).toEqual(['careers.why.brightest:Making']);
    expect(whyLines({ areas: [{ name: 'Making' }, { name: 'Thinking' }], brightest: null, notes: [] }, t)).toEqual(['careers.why.uses:Making & Thinking']);
    expect(whyLines({ areas: [], brightest: null, notes: [] }, t)).toEqual([]);
  });
  it('shows one NQF level or a range', () => {
    expect(nqfLabel({ min: 4, max: 4 }, t)).toBe('careers.nqf:4');
    expect(nqfLabel({ min: 6, max: 8 }, t)).toBe('careers.nqf:6–8');
    expect(nqfLabel(null, t)).toBeNull();
  });
  it('reads a short line to little ones and the full text to older learners', () => {
    const page = { name: 'Nurse', about: 'Cares for people.', day: 'Checks patients.', little: 'Nurses help us get better.' };
    expect(careerSpeech(page, true)).toBe('Nurse. Nurses help us get better.');
    expect(careerSpeech(page)).toBe('Nurse Cares for people. Checks patients.');
  });
});
