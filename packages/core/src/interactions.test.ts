import { describe, expect, it } from 'vitest';
import fixtures from './interactions.fixtures.json';
import { forLearner, mark, parseNumber, type QuestionBody, type Response } from './interactions';

describe('interaction marking (shared fixtures, also run by the API)', () => {
  for (const f of fixtures as { name: string; body: QuestionBody; response: Response | null; expect: { correct: boolean; partial: number; misconception?: string } }[]) {
    it(f.name, () => {
      const m = mark(f.body, f.response);
      expect(m.correct).toBe(f.expect.correct);
      expect(m.partial).toBeCloseTo(f.expect.partial, 6);
      expect(m.misconception).toBe(f.expect.misconception);
    });
  }
});

describe('forLearner', () => {
  it('never carries the answer, solution or misconceptions', () => {
    for (const f of fixtures as { body: QuestionBody }[]) {
      const out = forLearner(f.body);
      for (const key of ['correct', 'answer', 'correct_order', 'pairs', 'accept', 'solution', 'misconceptions', 'tolerance']) expect(out).not.toHaveProperty(key);
    }
  });
});

it('parses numbers the way the server does', () => {
  expect(parseNumber('1 1/2')).toBe(1.5);
  expect(parseNumber('R12,50')).toBe(12.5);
  expect(parseNumber('75%')).toBe(0.75);
  expect(parseNumber('12 cm')).toBe(12);
  expect(parseNumber('abc')).toBeNull();
});

import { climb } from './interactions';

it('climbs the coach ladder like the server', () => {
  let l = { difficulty: 2, right: 0, wrong: 0 };
  l = climb(l, true);
  expect(l.difficulty).toBe(2);
  l = climb(l, true);
  expect(l.difficulty).toBe(3);
  l = climb(l, false);
  expect(l.difficulty).toBe(3);
  const down = climb(l, false);
  expect(down).toMatchObject({ difficulty: 2, offerHelp: true });
  expect(climb({ difficulty: 5, right: 1, wrong: 0 }, true).difficulty).toBe(5);
  expect(climb({ difficulty: 1, right: 0, wrong: 1 }, false).difficulty).toBe(1);
});
