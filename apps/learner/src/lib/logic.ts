/**
 * Pure rules for the learner app (no React Native imports, so Vitest can run
 * them in CI). The shared age, PIN and network rules live in @lumora/core.
 */
import type { WorldKey } from './api';

/** Navigation pattern per world (Design D v2.1). */
export type NavPattern = 'pictures' | 'bar' | 'dock';

export function navFor(world: WorldKey): NavPattern {
  return world === 'little' ? 'pictures' : world === 'rising' ? 'bar' : 'dock';
}

/** Read-aloud default per world: always for Little Builders, on request otherwise. */
export function speaksAutomatically(world: WorldKey): boolean {
  return world === 'little';
}

export interface Voice {
  identifier: string;
  language: string;
  quality?: string;
}

/**
 * Picks the device voice for a home language: the exact South African voice
 * if the phone has it (e.g. zu-ZA), otherwise South African English, then any
 * English voice. Many phones have no isiZulu voice yet; the server-side
 * speech provider (Sprint 2 tester) fills that gap.
 */
export function pickVoice(voices: Voice[], language: string): { voice?: Voice; locale: string; fellBack: boolean } {
  const wanted = `${language}-ZA`.toLowerCase();
  const norm = (v: Voice) => v.language.toLowerCase().replace('_', '-');
  const best = (list: Voice[]) => list.find((v) => v.quality === 'Enhanced') ?? list[0];

  const exact = voices.filter((v) => norm(v) === wanted);
  if (exact.length) return { voice: best(exact), locale: wanted, fellBack: false };
  const zaEnglish = voices.filter((v) => norm(v) === 'en-za');
  if (zaEnglish.length) return { voice: best(zaEnglish), locale: 'en-ZA', fellBack: language !== 'en' };
  const english = voices.filter((v) => norm(v).startsWith('en'));
  return { voice: best(english), locale: 'en-ZA', fellBack: language !== 'en' };
}

/** "Good morning" etc. for the learner's local time. */
export function partOfDay(date: Date = new Date()): 'morning' | 'afternoon' | 'evening' {
  const h = date.getHours();
  return h < 12 ? 'morning' : h < 17 ? 'afternoon' : 'evening';
}

/** Splits text into words for the "highlight as spoken" effect, keeping punctuation with the word. */
export function words(text: string): string[] {
  return text.split(/\s+/).filter(Boolean);
}

/** Rough word timing when the device gives no word events: ~2.6 words a second for child-paced speech. */
export function wordIndexAt(elapsedMs: number, wordCount: number, rate = 0.9): number {
  const perWord = 385 / rate;
  return Math.min(wordCount - 1, Math.floor(elapsedMs / perWord));
}

/** Milliseconds until the next local midnight (to re-check the world on a birthday). */
export function msUntilMidnight(now: Date = new Date()): number {
  const next = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
  return next.getTime() - now.getTime();
}

/** Website paths in notifications → app screens. */
export function appRoute(url: string | undefined): string | null {
  if (!url) return null;
  const child = /^\/parent\/children\/([0-9a-f-]+)/.exec(url);
  if (child) return `/family/${child[1]}`;
  if (url.startsWith('/learn/me')) return '/me';
  if (url.startsWith('/learn/topics/')) return `/topic/${url.split('/')[3]}`;
  if (url.startsWith('/learn')) return '/';
  if (url.startsWith('/parent')) return '/who';
  return null;
}
