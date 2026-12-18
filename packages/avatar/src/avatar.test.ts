import { describe, expect, it } from 'vitest';
import { CLOTHING_COLOURS, DEFAULT_CHOICE, ITEMS, SKIN_TONES, draw, itemsFor, normalise, owned, problems, randomChoice, toSvg, type AvatarWorld } from './index';

const WORLDS: AvatarWorld[] = ['little', 'rising', 'future'];

describe('catalogue', () => {
  it('has the starter range Lumora asked for', () => {
    const hair = itemsFor('hair').map((i) => i.key);
    for (const style of ['braids', 'cornrows', 'bantu-knots', 'locs', 'afro', 'puffs', 'fade', 'twists', 'doek', 'beanie', 'hijab', 'plaits', 'short-crop', 'ponytail', 'buzz', 'curly-top']) {
      expect(hair).toContain(style);
    }
    expect(SKIN_TONES).toHaveLength(10);
    expect(itemsFor('top').some((i) => i.key.startsWith('school-'))).toBe(true);
  });

  it('gives every item a unique key, and every locked item a way to earn it', () => {
    expect(new Set(ITEMS.map((i) => i.key)).size).toBe(ITEMS.length);
    for (const i of ITEMS.filter((x) => x.unlock !== 'starter')) expect(i.hint, i.key).toBeTruthy();
    for (const i of ITEMS.filter((x) => x.unlock === 'milestone')) expect(i.milestone, i.key).toBeTruthy();
  });

  it('never prices an item: items are earned, not bought', () => {
    for (const i of ITEMS) expect(Object.keys(i).some((k) => /price|cost|coin|buy/i.test(k)), i.key).toBe(false);
  });
});

describe('drawing', () => {
  it('draws every item in every world with valid path data', () => {
    for (const world of WORLDS) {
      for (const it of ITEMS) {
        const shapes = draw({ ...DEFAULT_CHOICE, [it.slot]: it.key }, world);
        expect(shapes.length).toBeGreaterThan(10);
        for (const s of shapes) {
          expect(s.d, `${it.key} ${world}`).toMatch(/^M[-\d.]/);
          expect(s.d).not.toMatch(/NaN|undefined|Infinity/);
        }
      }
    }
  });

  it('keeps the same choice across worlds while the proportions change', () => {
    const choice = { ...DEFAULT_CHOICE, hair: 'braids', skin: 7 };
    const little = toSvg(choice, 'little');
    const future = toSvg(choice, 'future');
    expect(little).not.toBe(future);
    expect(little).toContain(SKIN_TONES[7]);
    expect(future).toContain(SKIN_TONES[7]);
  });

  it('draws every pose in every world, holding items in the raised hand', () => {
    for (const world of WORLDS) {
      for (const pose of ['stand', 'wave', 'cheer'] as const) {
        const svg = toSvg({ ...DEFAULT_CHOICE, pose, held: 'trophy' }, world);
        expect(svg).not.toMatch(/NaN|undefined/);
      }
      expect(toSvg({ ...DEFAULT_CHOICE, pose: 'cheer' }, world)).not.toBe(toSvg(DEFAULT_CHOICE, world));
    }
    expect(problems({ ...DEFAULT_CHOICE, pose: 'dab' as never }, [], 'rising')[0]?.slot).toBe('pose');
  });

  it('uses the chosen colours', () => {
    expect(toSvg({ ...DEFAULT_CHOICE, topColour: 'purple' }, 'rising')).toContain(CLOTHING_COLOURS.purple);
  });
});

describe('choices', () => {
  it('only allows unlocked items that suit the world', () => {
    expect(problems(DEFAULT_CHOICE, [], 'little')).toEqual([]);
    expect(problems({ ...DEFAULT_CHOICE, headwear: 'crown' }, [], 'rising')[0]?.message).toContain('not unlocked');
    expect(problems({ ...DEFAULT_CHOICE, headwear: 'crown' }, ['crown'], 'rising')).toEqual([]);
    // Career items are for The Studio, even once earned.
    expect(problems({ ...DEFAULT_CHOICE, top: 'lab-coat' }, ['lab-coat'], 'rising')).toHaveLength(1);
    expect(problems({ ...DEFAULT_CHOICE, top: 'lab-coat' }, ['lab-coat'], 'future')).toEqual([]);
    expect(problems({ ...DEFAULT_CHOICE, hair: 'cap' }, [], 'rising')[0]?.message).toBe('Unknown item.');
    expect(problems({ ...DEFAULT_CHOICE, skin: 10 }, [], 'rising')[0]?.slot).toBe('skin');
  });

  it('repairs a stored choice instead of failing', () => {
    const repaired = normalise({ hair: 'locs', top: 'lab-coat', skin: 99 } as never, [], 'rising');
    expect(repaired.hair).toBe('locs');
    expect(repaired.top).toBe(DEFAULT_CHOICE.top);
    expect(repaired.skin).toBe(DEFAULT_CHOICE.skin);
  });

  it('makes random looks only from the learner’s own items', () => {
    let seed = 1;
    const rand = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
    for (let k = 0; k < 200; k++) {
      const world = WORLDS[k % 3]!;
      expect(problems(randomChoice([], world, rand), [], world)).toEqual([]);
    }
    expect(owned([], 'future').some((i) => i.unlock !== 'starter')).toBe(false);
  });
});

describe('server copy', () => {
  it('matches the catalogue the API seeds and validates against', async () => {
    const { readFileSync } = await import('node:fs');
    const here = new URL('.', import.meta.url).pathname;
    const server = readFileSync(`${here}../../../apps/api/database/data/avatar-catalogue.json`, 'utf8');
    const shared = readFileSync(`${here}catalogue.json`, 'utf8');
    expect(server, 'Copy packages/avatar/src/catalogue.json to apps/api/database/data/avatar-catalogue.json').toBe(shared);
  });

  it('lists the same palettes as the drawing code', async () => {
    const data = (await import('./catalogue.json')).default;
    const { HAIR_COLOURS } = await import('./model');
    expect(data.skinTones).toBe(SKIN_TONES.length);
    expect(data.hairColours).toEqual(Object.keys(HAIR_COLOURS));
    expect(data.clothingColours).toEqual(Object.keys(CLOTHING_COLOURS));
    expect(data.poses).toEqual(['stand', 'wave', 'cheer']);
  });
});
