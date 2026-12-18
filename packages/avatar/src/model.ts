/**
 * Avatar model: slots, palettes, the catalogue and a learner's choice.
 *
 * A choice is stored once (slot → item, plus colours). Each age world draws
 * its own version of the same choice, so braids stay braids and the skin
 * tone carries over when a learner moves from Little to Rising to Future.
 */
import catalogue from './catalogue.json';

export type AvatarWorld = 'little' | 'rising' | 'future';

export type Slot = 'face' | 'eyes' | 'hair' | 'top' | 'bottom' | 'shoes' | 'glasses' | 'headwear' | 'accessory' | 'held';

/** Slots a learner may leave empty. */
export const OPTIONAL_SLOTS: readonly Slot[] = ['glasses', 'headwear', 'accessory', 'held'];

export const SLOTS: readonly Slot[] = ['face', 'eyes', 'hair', 'top', 'bottom', 'shoes', 'glasses', 'headwear', 'accessory', 'held'];

export type UnlockRule = 'starter' | 'milestone' | 'hq_grant';

export interface AvatarItem {
  key: string;
  slot: Slot;
  name: string;
  unlock: UnlockRule;
  /** The youngest world that can wear it (career items are for The Studio). */
  world?: AvatarWorld;
  /** Which milestone earns it, for milestone items. */
  milestone?: string;
  /** "Earn this by…" text for locked items. */
  hint?: string;
}

export const CATALOGUE_VERSION: number = catalogue.version;
export const ITEMS: readonly AvatarItem[] = catalogue.items as AvatarItem[];

export function item(key: string | null | undefined): AvatarItem | undefined {
  return key ? ITEMS.find((i) => i.key === key) : undefined;
}

export function itemsFor(slot: Slot): AvatarItem[] {
  return ITEMS.filter((i) => i.slot === slot);
}

/** Ten skin tones, light to deep. Stored by index so the order never changes meaning. */
export const SKIN_TONES = ['#F9DCC4', '#F1C7A5', '#E3AD86', '#D39A6A', '#C08356', '#A86B43', '#8D5534', '#744327', '#5B331D', '#432516'] as const;

export const HAIR_COLOURS = {
  black: '#1F1A17',
  'dark-brown': '#3B2A20',
  brown: '#6B4630',
  auburn: '#8E3B26',
  blonde: '#D8B062',
  grey: '#A7A3A0',
  burgundy: '#6E1F3A',
  blue: '#2E5AAC',
  pink: '#E56B9A',
} as const;

export const CLOTHING_COLOURS = {
  coral: '#EF5B37',
  yellow: '#F5C84B',
  sky: '#7CC8FF',
  green: '#2FA36B',
  navy: '#1F3A5F',
  grey: '#8A94A6',
  white: '#F4F4EE',
  maroon: '#7A2335',
  purple: '#6B4FBB',
  black: '#202833',
} as const;

export type HairColour = keyof typeof HAIR_COLOURS;
export type ClothingColour = keyof typeof CLOTHING_COLOURS;

export interface AvatarChoice {
  /** Index into SKIN_TONES (0 = lightest). */
  skin: number;
  face: string;
  eyes: string;
  hair: string;
  hairColour: HairColour;
  /** Colour of a doek, beanie or hijab. */
  fabricColour: ClothingColour;
  top: string;
  topColour: ClothingColour;
  bottom: string;
  bottomColour: ClothingColour;
  shoes: string;
  shoesColour: ClothingColour;
  glasses: string | null;
  headwear: string | null;
  accessory: string | null;
  held: string | null;
  /** Pose (Rising Builders and The Studio): standing, waving or cheering. Optional for older saved avatars. */
  pose?: Pose;
}

export const POSES = ['stand', 'wave', 'cheer'] as const;
export type Pose = (typeof POSES)[number];

export const DEFAULT_CHOICE: AvatarChoice = {
  skin: 6,
  face: 'face-round',
  eyes: 'eyes-bright',
  hair: 'puffs',
  hairColour: 'black',
  fabricColour: 'coral',
  top: 'tshirt',
  topColour: 'coral',
  bottom: 'trousers',
  bottomColour: 'navy',
  shoes: 'sneakers',
  shoesColour: 'navy',
  glasses: null,
  headwear: null,
  accessory: null,
  held: null,
  pose: 'stand',
};

const ORDER: Record<AvatarWorld, number> = { little: 0, rising: 1, future: 2 };

/** Can this item be worn in this world (age), ignoring whether it is earned? */
export function wearableIn(it: AvatarItem, world: AvatarWorld): boolean {
  return it.world === undefined || ORDER[world] >= ORDER[it.world];
}

/** Items a learner can use now: starter items plus those earned or granted. */
export function owned(earned: readonly string[], world: AvatarWorld): AvatarItem[] {
  return ITEMS.filter((i) => (i.unlock === 'starter' || earned.includes(i.key)) && wearableIn(i, world));
}

export interface ChoiceProblem {
  slot: keyof AvatarChoice;
  message: string;
}

/**
 * Checks a choice against the catalogue, palettes and the learner's items.
 * The server runs the same rules (AvatarService) before saving.
 */
export function problems(choice: AvatarChoice, earned: readonly string[], world: AvatarWorld): ChoiceProblem[] {
  const out: ChoiceProblem[] = [];
  const mine = new Set(owned(earned, world).map((i) => i.key));
  if (!Number.isInteger(choice.skin) || choice.skin < 0 || choice.skin >= SKIN_TONES.length) out.push({ slot: 'skin', message: 'Unknown skin tone.' });
  if (!(choice.hairColour in HAIR_COLOURS)) out.push({ slot: 'hairColour', message: 'Unknown hair colour.' });
  if (choice.pose !== undefined && !POSES.includes(choice.pose)) out.push({ slot: 'pose', message: 'Unknown pose.' });
  for (const key of ['fabricColour', 'topColour', 'bottomColour', 'shoesColour'] as const) {
    if (!(choice[key] in CLOTHING_COLOURS)) out.push({ slot: key, message: 'Unknown colour.' });
  }
  for (const slot of SLOTS) {
    const key = choice[slot];
    if (key === null) {
      if (!OPTIONAL_SLOTS.includes(slot)) out.push({ slot, message: 'Choose one.' });
      continue;
    }
    const it = item(key);
    if (!it || it.slot !== slot) out.push({ slot, message: 'Unknown item.' });
    else if (!mine.has(key)) out.push({ slot, message: `${it.name} is not unlocked yet.` });
  }
  return out;
}

/** Keeps every valid part of a stored choice and fills the rest from the default. */
export function normalise(input: Partial<AvatarChoice> | null | undefined, earned: readonly string[] = [], world: AvatarWorld = 'rising'): AvatarChoice {
  const merged = { ...DEFAULT_CHOICE, ...(input ?? {}) } as AvatarChoice;
  for (const p of problems(merged, earned, world)) {
    (merged as unknown as Record<string, unknown>)[p.slot] = DEFAULT_CHOICE[p.slot];
  }
  return merged;
}

/** A random look from the learner's own items (the builder's "Surprise me"). */
export function randomChoice(earned: readonly string[], world: AvatarWorld, rand: () => number = Math.random): AvatarChoice {
  const pick = <T,>(list: readonly T[]): T => list[Math.floor(rand() * list.length) % list.length] as T;
  const mine = owned(earned, world);
  const of = (slot: Slot) => mine.filter((i) => i.slot === slot).map((i) => i.key);
  const maybe = (slot: Slot) => (rand() < 0.35 && of(slot).length > 0 ? pick(of(slot)) : null);
  const clothes = Object.keys(CLOTHING_COLOURS) as ClothingColour[];

  return {
    skin: Math.floor(rand() * SKIN_TONES.length) % SKIN_TONES.length,
    face: pick(of('face')),
    eyes: pick(of('eyes')),
    hair: pick(of('hair')),
    hairColour: pick(Object.keys(HAIR_COLOURS).slice(0, 6) as HairColour[]),
    fabricColour: pick(clothes),
    top: pick(of('top')),
    topColour: pick(clothes),
    bottom: pick(of('bottom')),
    bottomColour: pick(clothes),
    shoes: pick(of('shoes')),
    shoesColour: pick(clothes),
    glasses: maybe('glasses'),
    headwear: maybe('headwear'),
    accessory: maybe('accessory'),
    held: maybe('held'),
    pose: world === 'little' ? 'stand' : pick(POSES),
  };
}
