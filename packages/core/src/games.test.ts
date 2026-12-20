import { describe, expect, it } from 'vitest';
import fixtures from './games.fixtures.json';
import { GAMES, MAX_LEVEL, PHONICS, ROUND_SIZE, levelAfter, makeRound, praise, songsForLevel, type GameKey, type PlayResult } from './games';

describe('early learning games (Sprint 11A)', () => {
  for (const f of fixtures.levels as { name: string; game: GameKey; recent: PlayResult[]; expected: number }[]) {
    it(`levels: ${f.name}`, () => expect(levelAfter(f.game, f.recent)).toBe(f.expected));
  }

  it('makes valid, varied rounds for every game, level and language', () => {
    for (const game of GAMES.filter((g) => g !== 'songs')) {
      for (let level = 1; level <= MAX_LEVEL[game]; level++) {
        for (const lang of ['en', 'zu'] as const) {
          for (let seed = 1; seed <= 40; seed++) {
            const round = makeRound(game, level, seed, lang);
            expect(round).toHaveLength(ROUND_SIZE);
            for (const q of round) {
              expect(q.answer).toBeGreaterThanOrEqual(0);
              expect(q.answer).toBeLessThan(q.choices.length);
              expect(new Set(q.choices.map((c) => JSON.stringify(c.kind === 'shape' && game !== 'shapes' ? c : c.kind === 'shape' && level < 4 ? c.shape : c))).size).toBe(q.choices.length);
              expect(q.say.en.length).toBeGreaterThan(3);
              expect(q.say.zu.length).toBeGreaterThan(3);
              if (q.picture) {
                const right = q.choices[q.answer]!;
                expect(right.kind === 'number' && right.value).toBe(q.picture.count);
              }
            }
          }
        }
      }
    }
  });

  it('is the same for the same seed and different for another', () => {
    expect(makeRound('counting', 3, 42)).toEqual(makeRound('counting', 3, 42));
    expect(makeRound('counting', 3, 42)).not.toEqual(makeRound('counting', 3, 43));
  });

  it('asks "which has more?" with two different groups at counting level 4', () => {
    for (const q of makeRound('counting', 4, 7)) {
      const a = q.choices[0]!;
      const b = q.choices[1]!;
      expect(a.kind).toBe('group');
      expect(a.kind === 'group' && b.kind === 'group' && a.count !== b.count).toBe(true);
      const right = q.choices[q.answer]!;
      expect(right.kind === 'group' && right.count).toBe(Math.max(...q.choices.map((c) => (c.kind === 'group' ? c.count : 0))));
    }
  });

  it('uses isiZulu syllables for isiZulu sounds and SA phonics order in English', () => {
    expect(makeRound('sounds', 1, 3, 'zu').every((q) => q.choices.every((c) => c.kind === 'letter' && /^[bmlnk][aeiou]$/.test(c.text)))).toBe(true);
    const firstFour = PHONICS.slice(0, 4).map((p) => p.letter);
    expect(makeRound('sounds', 1, 3, 'en').every((q) => q.choices.every((c) => c.kind === 'letter' && firstFour.includes(c.text)))).toBe(true);
  });

  it('needs both colour and shape at shapes level 4', () => {
    for (const q of makeRound('shapes', 4, 11)) {
      const right = q.choices[q.answer]!;
      expect(q.choices.filter((c) => c.kind === 'shape' && right.kind === 'shape' && c.shape === right.shape && c.colour === right.colour)).toHaveLength(1);
    }
  });

  it('opens songs by level and praises without scores', () => {
    expect(songsForLevel(1)).toHaveLength(1);
    expect(songsForLevel(9)).toHaveLength(3);
    expect(makeRound('songs', 1, 1)).toEqual([]);
    expect(praise(5, 5, 0).en).not.toMatch(/\d/);
    expect(praise(1, 5, 0).en).toMatch(/trying/);
  });
});
