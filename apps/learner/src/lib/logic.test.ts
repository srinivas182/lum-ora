import { describe, expect, it } from 'vitest';
import { appRoute, msUntilMidnight, navFor, partOfDay, pickVoice, speaksAutomatically, wordIndexAt, words } from './logic';

describe('navigation per world', () => {
  it('uses pictures, a bar, then a dock', () => {
    expect(navFor('little')).toBe('pictures');
    expect(navFor('rising')).toBe('bar');
    expect(navFor('future')).toBe('dock');
  });

  it('reads aloud automatically only for Little Builders', () => {
    expect(speaksAutomatically('little')).toBe(true);
    expect(speaksAutomatically('rising')).toBe(false);
    expect(speaksAutomatically('future')).toBe(false);
  });
});

describe('read-aloud voice', () => {
  const voices = [
    { identifier: 'en-us', language: 'en-US' },
    { identifier: 'en-za', language: 'en_ZA' },
    { identifier: 'zu-za', language: 'zu-ZA' },
  ];

  it('uses the isiZulu voice when the phone has it', () => {
    expect(pickVoice(voices, 'zu')).toMatchObject({ voice: { identifier: 'zu-za' }, locale: 'zu-za', fellBack: false });
  });

  it('falls back to South African English, then any English', () => {
    expect(pickVoice(voices.slice(0, 2), 'zu')).toMatchObject({ voice: { identifier: 'en-za' }, fellBack: true });
    expect(pickVoice(voices.slice(0, 1), 'en')).toMatchObject({ voice: { identifier: 'en-us' }, fellBack: false });
    expect(pickVoice([], 'xh').voice).toBeUndefined();
  });
});

describe('helpers', () => {
  it('knows the part of the day', () => {
    expect(partOfDay(new Date(2026, 0, 1, 8))).toBe('morning');
    expect(partOfDay(new Date(2026, 0, 1, 14))).toBe('afternoon');
    expect(partOfDay(new Date(2026, 0, 1, 19))).toBe('evening');
  });

  it('times words for highlighting', () => {
    expect(words('Tap a flower to play, Lwazi!')).toHaveLength(6);
    expect(wordIndexAt(0, 6)).toBe(0);
    expect(wordIndexAt(10_000, 6)).toBe(5);
  });

  it('counts down to midnight', () => {
    expect(msUntilMidnight(new Date(2026, 0, 1, 23, 59, 0))).toBe(60_000);
  });
});

describe('appRoute', () => {
  it('maps notification links to app screens', () => {
    expect(appRoute('/parent/children/0b8f6a8e-1c2d-4e5f-8a9b-0c1d2e3f4a5b')).toBe('/family/0b8f6a8e-1c2d-4e5f-8a9b-0c1d2e3f4a5b');
    expect(appRoute('/learn/me')).toBe('/me');
    expect(appRoute('/learn/topics/abc')).toBe('/topic/abc');
    expect(appRoute('/learn/home')).toBe('/');
    expect(appRoute('https://evil.example')).toBeNull();
    expect(appRoute(undefined)).toBeNull();
  });
});
