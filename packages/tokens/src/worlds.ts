import { brand, type MasteryLevel } from './brand';

export const worldKeys = ['little', 'rising', 'future'] as const;
export type WorldKey = (typeof worldKeys)[number];

export interface WorldTheme {
  key: WorldKey;
  /** Learner-facing age band name. */
  band: string;
  /** Name of the visual world. */
  name: string;
  ages: { from: number; to: number };
  colors: {
    background: string;
    backgroundAlt: string;
    surface: string;
    text: string;
    textMuted: string;
    /** Main call-to-action fill. Text on it is always `onPrimary`. */
    primary: string;
    onPrimary: string;
    accent: string;
    accentSoft: string;
    /** Small labels and links: meets 4.5:1 on `surface`. */
    accentText: string;
    border: string;
  };
  mastery: Record<MasteryLevel, { background: string; text: string }>;
  radius: { sm: number; md: number; lg: number; pill: number };
  /** Minimum touch target in px for this age group. */
  touchTarget: number;
  /** Multiplier on the base type scale (younger learners read bigger text). */
  typeScale: number;
  /** Whether prompts are read aloud by default. */
  speakPrompts: boolean;
}

export const worlds: Record<WorldKey, WorldTheme> = {
  little: {
    key: 'little',
    band: 'Little Builders',
    name: 'Sunny Clay',
    ages: { from: 1, to: 7 },
    colors: {
      background: '#F5F7FA',
      backgroundAlt: '#FFF6DA',
      surface: brand.white,
      text: brand.charcoal,
      textMuted: brand.muted,
      primary: brand.yellow,
      onPrimary: brand.charcoal,
      accent: '#7CC8FF',
      accentSoft: '#D8F0FF',
      accentText: '#8A6A0A',
      border: '#E3E7EE',
    },
    mastery: {
      not_started: { background: '#EEF1F6', text: '#566173' },
      practising: { background: '#FFF1C2', text: '#7A5C00' },
      confident: { background: '#FFE08A', text: '#5C4500' },
      mastered: { background: brand.yellow, text: brand.charcoal },
    },
    radius: { sm: 16, md: 24, lg: 34, pill: 999 },
    touchTarget: 64,
    typeScale: 1.25,
    speakPrompts: true,
  },
  rising: {
    key: 'rising',
    band: 'Rising Builders',
    name: 'Sunrise Trail',
    ages: { from: 8, to: 13 },
    colors: {
      background: '#FFF4EE',
      backgroundAlt: '#FFE7DA',
      surface: brand.white,
      text: brand.charcoal,
      textMuted: '#7B6A66',
      primary: brand.yellow,
      onPrimary: brand.charcoal,
      accent: '#EF5B37',
      accentSoft: '#FFEDE4',
      accentText: '#B23A1E',
      border: '#FFE1D3',
    },
    mastery: {
      not_started: { background: '#F1ECEA', text: '#6E5E5A' },
      practising: { background: '#FFF1C2', text: '#7A5C00' },
      confident: { background: '#FFE1D3', text: '#B23A1E' },
      mastered: { background: '#CF4426', text: brand.white },
    },
    radius: { sm: 12, md: 20, lg: 28, pill: 999 },
    touchTarget: 52,
    typeScale: 1.1,
    speakPrompts: false,
  },
  future: {
    key: 'future',
    band: 'Future Builders',
    name: 'The Studio',
    ages: { from: 14, to: 18 },
    colors: {
      background: brand.canvas,
      backgroundAlt: '#EEF1F6',
      surface: brand.white,
      text: brand.charcoal,
      textMuted: brand.muted,
      primary: brand.charcoal,
      onPrimary: brand.white,
      accent: brand.yellow,
      accentSoft: '#FFF6DA',
      accentText: '#8A6A0A',
      border: '#E3E7EE',
    },
    mastery: {
      not_started: { background: '#EEF1F6', text: '#566173' },
      practising: { background: '#FFF6DA', text: '#7A5C00' },
      confident: { background: '#E6EBF2', text: brand.slate },
      mastered: { background: brand.charcoal, text: brand.yellow },
    },
    radius: { sm: 10, md: 16, lg: 22, pill: 999 },
    touchTarget: 44,
    typeScale: 1,
    speakPrompts: false,
  },
};
