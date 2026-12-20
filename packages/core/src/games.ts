/**
 * Early learning games for ages 1–7 (Sprint 11A, S11-1…S11-3), shared by the
 * website and the app. Rounds are generated from small rules with a seeded
 * random generator, so they work offline, need no AI and are the same on
 * every device for the same seed. No points or timers: a round ends with
 * praise, and the level adapts quietly (levelAfter).
 */

export type GameKey = 'sounds' | 'counting' | 'shapes' | 'songs';
export type GameLang = 'en' | 'zu';
export type Text = { en: string; zu: string };

export const GAMES: GameKey[] = ['sounds', 'counting', 'shapes', 'songs'];
export const ROUND_SIZE = 5;
export const MAX_LEVEL: Record<GameKey, number> = { sounds: 5, counting: 5, shapes: 4, songs: 3 };

/** Strength Map area for each game (S11-1 → 11A spec). */
export const GAME_AREA: Record<GameKey, string> = { sounds: 'thinking', counting: 'thinking', shapes: 'making', songs: 'creating' };

export const GAME_ICON: Record<GameKey, string> = { sounds: '🔤', counting: '🔢', shapes: '🔺', songs: '🎵' };

export type ShapeKind = 'circle' | 'square' | 'triangle' | 'rectangle' | 'star' | 'heart';
export type ShapeColour = 'red' | 'blue' | 'yellow' | 'green';

export type GameChoice =
  | { kind: 'letter'; text: string }
  | { kind: 'number'; value: number }
  | { kind: 'group'; emoji: string; count: number }
  | { kind: 'shape'; shape: ShapeKind; colour: ShapeColour };

export interface GameQuestion {
  /** What Lumi says (spoken; also shown for grown-ups). */
  say: Text;
  /** A picture to look at, for counting. */
  picture?: { emoji: string; count: number } | null;
  choices: GameChoice[];
  answer: number;
}

export interface SongLine { text: Text; beats: number }
export interface Song { key: string; title: Text; lines: SongLine[] }

/** Mulberry32: tiny, fast and the same in every JavaScript engine. */
export function seeded(seed: number): () => number {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

const pick = <T,>(rnd: () => number, list: readonly T[]): T => list[Math.floor(rnd() * list.length)]!;
function shuffle<T>(rnd: () => number, list: T[]): T[] {
  const out = [...list];
  for (let i = out.length - 1; i > 0; i--) {
    const j = Math.floor(rnd() * (i + 1));
    [out[i], out[j]] = [out[j]!, out[i]!];
  }
  return out;
}
/** `n` different items from `pool` including `must`. */
function withDistractors<T>(rnd: () => number, must: T, pool: readonly T[], n: number, same: (a: T, b: T) => boolean = (a, b) => a === b): T[] {
  const others = shuffle(rnd, pool.filter((p) => !same(p, must))).slice(0, n - 1);
  return shuffle(rnd, [must, ...others]);
}

// ── Sounds ────────────────────────────────────────────────────────────────
/** SA Grade R–1 phonics order, each with a word and picture to say it by. */
export const PHONICS: { letter: string; sound: string; word: string; emoji: string }[] = [
  { letter: 's', sound: 'sss', word: 'sun', emoji: '☀️' }, { letter: 'a', sound: 'a', word: 'apple', emoji: '🍎' },
  { letter: 't', sound: 't', word: 'tree', emoji: '🌳' }, { letter: 'p', sound: 'p', word: 'pot', emoji: '🍲' },
  { letter: 'i', sound: 'i', word: 'ink', emoji: '🖋️' }, { letter: 'n', sound: 'nnn', word: 'nest', emoji: '🪺' },
  { letter: 'm', sound: 'mmm', word: 'moon', emoji: '🌙' }, { letter: 'd', sound: 'd', word: 'dog', emoji: '🐕' },
  { letter: 'g', sound: 'g', word: 'goat', emoji: '🐐' }, { letter: 'o', sound: 'o', word: 'orange', emoji: '🍊' },
  { letter: 'c', sound: 'c', word: 'cat', emoji: '🐈' }, { letter: 'k', sound: 'k', word: 'kite', emoji: '🪁' },
  { letter: 'e', sound: 'e', word: 'egg', emoji: '🥚' }, { letter: 'u', sound: 'u', word: 'umbrella', emoji: '☂️' },
  { letter: 'r', sound: 'rrr', word: 'rain', emoji: '🌧️' }, { letter: 'h', sound: 'h', word: 'hat', emoji: '👒' },
  { letter: 'b', sound: 'b', word: 'ball', emoji: '⚽' }, { letter: 'f', sound: 'fff', word: 'fish', emoji: '🐟' },
  { letter: 'l', sound: 'lll', word: 'lion', emoji: '🦁' },
];
/** isiZulu syllables, in the order isiZulu readers usually start with. */
export const SYLLABLES: string[] = ['ba', 'be', 'bi', 'bo', 'bu', 'ma', 'me', 'mi', 'mo', 'mu', 'la', 'le', 'li', 'lo', 'lu', 'na', 'ne', 'ni', 'no', 'nu', 'ka', 'ke', 'ki', 'ko', 'ku'];
const SOUNDS_LEVELS = [{ pool: 4, choices: 2 }, { pool: 6, choices: 3 }, { pool: 12, choices: 3 }, { pool: 19, choices: 4 }, { pool: 19, choices: 4 }];
const SYLLABLE_LEVELS = [{ pool: 5, choices: 2 }, { pool: 10, choices: 3 }, { pool: 15, choices: 3 }, { pool: 20, choices: 4 }, { pool: 25, choices: 4 }];

function soundsQuestion(rnd: () => number, level: number, lang: GameLang): GameQuestion {
  if (lang === 'zu') {
    const l = SYLLABLE_LEVELS[level - 1]!;
    const pool = SYLLABLES.slice(0, l.pool);
    const target = pick(rnd, pool);
    const choices = withDistractors(rnd, target, pool, l.choices);
    return { say: { en: `Find “${target}”.`, zu: `Thola u-“${target}”.` }, choices: choices.map((text) => ({ kind: 'letter', text })), answer: choices.indexOf(target) };
  }
  const l = SOUNDS_LEVELS[level - 1]!;
  const pool = PHONICS.slice(0, l.pool);
  const target = pick(rnd, pool);
  const choices = withDistractors(rnd, target, pool, l.choices, (a, b) => a.letter === b.letter);
  // Level 5 asks by the word only ("Which letter does fish start with?").
  const say = level === 5
    ? { en: `Which letter does ${target.word} ${target.emoji} start with?`, zu: `${target.word} ${target.emoji} iqala ngaluphi uhlamvu?` }
    : { en: `Find the letter that says ${target.sound}, like ${target.word} ${target.emoji}.`, zu: `Thola uhlamvu oluthi ${target.sound}, njengo-${target.word} ${target.emoji}.` };
  return { say, choices: choices.map((p) => ({ kind: 'letter', text: p.letter })), answer: choices.findIndex((p) => p.letter === target.letter) };
}

// ── Counting ──────────────────────────────────────────────────────────────
const COUNT_EMOJI = ['⭐', '🍎', '🐞', '🎈', '🐟', '🌼', '🚗', '🍌'];
const COUNT_LEVELS = [{ max: 3, choices: 3 }, { max: 5, choices: 3 }, { max: 10, choices: 4 }, { max: 10, choices: 2, more: true }, { max: 20, choices: 4 }];
const ZU_THINGS: Record<string, string> = { '⭐': 'izinkanyezi', '🍎': 'ama-apula', '🐞': 'izinambuzane', '🎈': 'amabhaluni', '🐟': 'izinhlanzi', '🌼': 'izimbali', '🚗': 'izimoto', '🍌': 'ubhanana' };
const EN_THINGS: Record<string, string> = { '⭐': 'stars', '🍎': 'apples', '🐞': 'ladybirds', '🎈': 'balloons', '🐟': 'fish', '🌼': 'flowers', '🚗': 'cars', '🍌': 'bananas' };

function countingQuestion(rnd: () => number, level: number): GameQuestion {
  const l = COUNT_LEVELS[level - 1]!;
  const emoji = pick(rnd, COUNT_EMOJI);
  if (l.more) {
    const a = 1 + Math.floor(rnd() * l.max);
    let b = 1 + Math.floor(rnd() * l.max);
    if (b === a) b = a === l.max ? a - 1 : a + 1;
    const groups: GameChoice[] = shuffle(rnd, [a, b]).map((count) => ({ kind: 'group', emoji, count }));
    const most = Math.max(a, b);
    return { say: { en: `Which has more ${EN_THINGS[emoji]}?`, zu: `Yikuphi okunezi-${ZU_THINGS[emoji]} eziningi?` }, choices: groups, answer: groups.findIndex((g) => g.kind === 'group' && g.count === most) };
  }
  const count = 1 + Math.floor(rnd() * l.max);
  const pool = Array.from({ length: l.max }, (_, i) => i + 1);
  const nums = withDistractors(rnd, count, pool, Math.min(l.choices, l.max));
  return {
    say: { en: `How many ${EN_THINGS[emoji]}?`, zu: `Zingaki ${ZU_THINGS[emoji]}?` },
    picture: { emoji, count },
    choices: nums.map((value) => ({ kind: 'number', value })),
    answer: nums.indexOf(count),
  };
}

// ── Shapes ────────────────────────────────────────────────────────────────
export const SHAPE_NAMES: Record<ShapeKind, Text> = {
  circle: { en: 'circle', zu: 'indingilizi' }, square: { en: 'square', zu: 'isikwele' }, triangle: { en: 'triangle', zu: 'unxantathu' },
  rectangle: { en: 'rectangle', zu: 'unxande' }, star: { en: 'star', zu: 'inkanyezi' }, heart: { en: 'heart', zu: 'inhliziyo' },
};
export const COLOUR_NAMES: Record<ShapeColour, Text> = { red: { en: 'red', zu: 'ebomvu' }, blue: { en: 'blue', zu: 'eluhlaza okwesibhakabhaka' }, yellow: { en: 'yellow', zu: 'ephuzi' }, green: { en: 'green', zu: 'eluhlaza' } };
const SHAPE_LEVELS: { shapes: ShapeKind[]; choices: number; colour: boolean }[] = [
  { shapes: ['circle', 'square', 'triangle'], choices: 2, colour: false },
  { shapes: ['circle', 'square', 'triangle', 'rectangle'], choices: 3, colour: false },
  { shapes: ['circle', 'square', 'triangle', 'rectangle', 'star', 'heart'], choices: 3, colour: false },
  { shapes: ['circle', 'square', 'triangle', 'rectangle', 'star', 'heart'], choices: 4, colour: true },
];
const COLOURS: ShapeColour[] = ['red', 'blue', 'yellow', 'green'];

function shapesQuestion(rnd: () => number, level: number): GameQuestion {
  const l = SHAPE_LEVELS[level - 1]!;
  const target: GameChoice & { kind: 'shape' } = { kind: 'shape', shape: pick(rnd, l.shapes), colour: pick(rnd, COLOURS) };
  if (!l.colour) {
    const shapes = withDistractors(rnd, target.shape, l.shapes, l.choices);
    const choices: GameChoice[] = shapes.map((shape) => ({ kind: 'shape', shape, colour: pick(rnd, COLOURS) }));
    return { say: { en: `Find the ${SHAPE_NAMES[target.shape].en}.`, zu: `Thola i-${SHAPE_NAMES[target.shape].zu}.` }, choices, answer: shapes.indexOf(target.shape) };
  }
  // Colour and shape: distractors share the shape or the colour, so both matter.
  const pool: { shape: ShapeKind; colour: ShapeColour }[] = [];
  for (const shape of l.shapes) for (const colour of COLOURS) pool.push({ shape, colour });
  const near = pool.filter((p) => (p.shape === target.shape) !== (p.colour === target.colour));
  const picked = withDistractors(rnd, { shape: target.shape, colour: target.colour }, near.concat([{ shape: target.shape, colour: target.colour }]), l.choices, (a, b) => a.shape === b.shape && a.colour === b.colour);
  return {
    say: { en: `Find the ${COLOUR_NAMES[target.colour].en} ${SHAPE_NAMES[target.shape].en}.`, zu: `Thola i-${SHAPE_NAMES[target.shape].zu} ${COLOUR_NAMES[target.colour].zu}.` },
    choices: picked.map((p) => ({ kind: 'shape', ...p })),
    answer: picked.findIndex((p) => p.shape === target.shape && p.colour === target.colour),
  };
}

/** A round of 5 questions for a game and level (songs have no questions). */
export function makeRound(game: GameKey, level: number, seed: number, lang: GameLang = 'en'): GameQuestion[] {
  if (game === 'songs') return [];
  const lv = Math.min(Math.max(1, Math.floor(level)), MAX_LEVEL[game]);
  const rnd = seeded(seed);
  const out: GameQuestion[] = [];
  let guard = 0;
  while (out.length < ROUND_SIZE && guard++ < 50) {
    const q = game === 'sounds' ? soundsQuestion(rnd, lv, lang) : game === 'counting' ? countingQuestion(rnd, lv) : shapesQuestion(rnd, lv);
    // No two identical questions in a row.
    const prev = out[out.length - 1];
    if (prev && JSON.stringify(prev.say) === JSON.stringify(q.say) && JSON.stringify(prev.picture) === JSON.stringify(q.picture)) continue;
    out.push(q);
  }
  return out;
}

// ── Songs ─────────────────────────────────────────────────────────────────
/** Lumora's own short songs (S11-1). Wording to be approved by Lumora; editable later. */
export const SONGS: Song[] = [
  { key: 'stars', title: { en: 'Little stars', zu: 'Izinkanyezi ezincane' }, lines: [
    { text: { en: 'One little star, shining bright,', zu: 'Inkanyezi eyodwa, ikhanya kakhulu,' }, beats: 4 },
    { text: { en: 'Two little stars, what a sight,', zu: 'Izinkanyezi ezimbili, zinhle kakhulu,' }, beats: 4 },
    { text: { en: 'Three, four, five, up in the sky,', zu: 'Ezintathu, ezine, ezinhlanu esibhakabhakeni,' }, beats: 4 },
    { text: { en: 'Count with Lumi, wave goodbye!', zu: 'Bala noLumi, sala kahle!' }, beats: 4 },
  ] },
  { key: 'sounds', title: { en: 'Sounds are fun', zu: 'Imisindo iyajabulisa' }, lines: [
    { text: { en: 'S says sss like a snake in the sun,', zu: 'Ba be bi bo bu, sicula sonke,' }, beats: 4 },
    { text: { en: 'A says a like an apple, yum yum,', zu: 'Ma me mi mo mu, siyafunda manje,' }, beats: 4 },
    { text: { en: 'T says t like a tap on the drum,', zu: 'La le li lo lu, kumnandi kakhulu,' }, beats: 4 },
    { text: { en: 'Sounds are fun for everyone!', zu: 'Imisindo iyajabulisa wonke umuntu!' }, beats: 4 },
  ] },
  { key: 'shapes', title: { en: 'Shapes everywhere', zu: 'Izimo yonke indawo' }, lines: [
    { text: { en: 'A circle is round like the sun in the sky,', zu: 'Indingilizi iyindilinga njengelanga,' }, beats: 4 },
    { text: { en: 'A square has four sides, all the same size,', zu: 'Isikwele sinezinhlangothi ezine ezilinganayo,' }, beats: 4 },
    { text: { en: 'A triangle has three, like a tent for me,', zu: 'Unxantathu unezinhlangothi ezintathu,' }, beats: 4 },
    { text: { en: 'Shapes, shapes, everywhere I see!', zu: 'Izimo, izimo, yonke indawo!' }, beats: 4 },
  ] },
];

/** Songs open by level: 1 song at level 1, all 3 at level 3. */
export function songsForLevel(level: number): Song[] {
  return SONGS.slice(0, Math.min(Math.max(1, level), SONGS.length));
}

// ── Levels ────────────────────────────────────────────────────────────────
export interface PlayResult { level: number; correct: number; total: number }

/**
 * The next level from the most recent plays (newest first): up after two
 * rounds at this level with at most one mistake each; down after a round
 * with three or more mistakes. Server and clients use the same rule.
 */
export function levelAfter(game: GameKey, recent: PlayResult[]): number {
  const current = recent[0]?.level ?? 1;
  const max = MAX_LEVEL[game];
  const last = recent[0];
  if (!last) return 1;
  if (last.total - last.correct >= 3) return Math.max(1, current - 1);
  const atLevel = recent.filter((p) => p.level === current).slice(0, 2);
  if (atLevel.length === 2 && atLevel.every((p) => p.total > 0 && p.total - p.correct <= 1)) return Math.min(max, current + 1);
  return current;
}

/** Lumi's praise after a round: never a score. */
export function praise(correct: number, total: number, seed: number): Text {
  const lines: Text[] = correct >= total - 1
    ? [{ en: 'Wow, you did it!', zu: 'Hhayi bo, wenzile!' }, { en: 'Super job!', zu: 'Wenze kahle kakhulu!' }, { en: 'You are a star!', zu: 'Uyinkanyezi!' }]
    : [{ en: 'Good trying! Let’s play again.', zu: 'Uzamile kahle! Masidlale futhi.' }, { en: 'Well done for trying!', zu: 'Wenze kahle ngokuzama!' }];
  return lines[Math.abs(seed) % lines.length]!;
}
