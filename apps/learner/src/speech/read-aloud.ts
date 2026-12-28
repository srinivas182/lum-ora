import { createAudioPlayer, setAudioModeAsync, type AudioPlayer } from 'expo-audio';
import * as Speech from 'expo-speech';
import { request } from '@/lib/api';
import { pickVoice } from '@/lib/logic';
import { getItem, setItem } from '@/lib/storage';

/**
 * Read-aloud. Sprint 1 uses the device's own text-to-speech (no data cost,
 * works offline). The interface lets a server-side voice (Azure / Google,
 * configured in HQ → Integrations from Sprint 2) replace it with no UI change.
 */
export interface ReadAloud {
  speak(text: string, options: { language: string; onStart?: () => void; onDone?: () => void }): Promise<void>;
  stop(): void;
}

let voiceCache: Speech.Voice[] | null = null;

export const deviceReadAloud: ReadAloud = {
  async speak(text, { language, onStart, onDone }) {
    Speech.stop();
    voiceCache ??= await Speech.getAvailableVoicesAsync().catch(() => []);
    const { voice, locale } = pickVoice(voiceCache.map((v) => ({ identifier: v.identifier, language: v.language, quality: String(v.quality) })), language);
    Speech.speak(text, {
      language: locale,
      voice: voice?.identifier,
      rate: 0.9, // a little slower for children
      pitch: 1.05,
      onStart,
      onDone,
      onStopped: onDone,
      onError: onDone,
    });
  },
  stop() {
    Speech.stop();
  },
};

/* ---- Sprint 4D: speed, server voices and reading content ---- */


export const SPEEDS = [0.8, 1, 1.2] as const;
const RATE_KEY = 'lumora.speech_rate';
let rate = 1;
let player: AudioPlayer | null = null;
const deviceOnly = new Set<string>();

export async function loadSpeechRate(): Promise<number> {
  const v = Number(await getItem(RATE_KEY));
  rate = (SPEEDS as readonly number[]).includes(v) ? v : 1;
  return rate;
}

export async function saveSpeechRate(value: number): Promise<void> {
  rate = value;
  await setItem(RATE_KEY, String(value));
}

function stopPlayer(): void {
  try {
    player?.pause();
    player?.remove();
  } catch {
    // already released
  }
  player = null;
}

/**
 * Reads one part of a published content item (Sprint 4D): the server voice
 * when HQ has chosen one for the language (a cached clip), otherwise the
 * device voice at the learner's speed. Resolves when reading ends.
 */
/** Splits text into sentences for highlighting while reading. */
export function sentences(text: string): string[] {
  return (text.match(/[^.!?]+[.!?]*["”’)]*\s*/g) ?? [text]).map((x) => x.trim()).filter(Boolean);
}

let generation = 0;

/**
 * Reads one part of a published content item (Sprint 4D): the server voice
 * when HQ has chosen one for the language (a cached clip), otherwise the
 * device voice sentence by sentence at the learner's speed, calling
 * onSentence so the screen can highlight it. Resolves when reading ends.
 */
export async function readContent(opts: { learnerUuid: string; token: string | null; item: string; part: string; text: string; language: string; onSentence?: (index: number) => void }): Promise<void> {
  stopReading();
  const mine = ++generation;
  if (!deviceOnly.has(opts.language)) {
    try {
      const { data } = await request<{ data: { source: 'device' | 'server'; url?: string } }>('GET', `/learners/${opts.learnerUuid}/speech?item=${encodeURIComponent(opts.item)}&part=${encodeURIComponent(opts.part)}`, undefined, opts.token);
      if (mine !== generation) return;
      if (data.source === 'server' && data.url) {
        await setAudioModeAsync({ playsInSilentMode: true }).catch(() => undefined);
        const p = createAudioPlayer(data.url);
        player = p;
        p.playbackRate = rate;
        await new Promise<void>((resolve) => {
          const sub = p.addListener('playbackStatusUpdate', (st) => {
            if (st.didJustFinish || mine !== generation) {
              sub.remove();
              resolve();
            }
          });
          p.play();
        });
        if (mine === generation) stopPlayer();
        return;
      }
      if (data.source === 'device') deviceOnly.add(opts.language);
    } catch {
      // Offline or failed: the device voice.
    }
  }
  voiceCache ??= await Speech.getAvailableVoicesAsync().catch(() => []);
  const { voice, locale } = pickVoice(voiceCache.map((v) => ({ identifier: v.identifier, language: v.language, quality: String(v.quality) })), opts.language);
  const parts = sentences(opts.text);
  for (let i = 0; i < parts.length && mine === generation; i++) {
    opts.onSentence?.(i);
    await new Promise<void>((resolve) => {
      Speech.speak(parts[i]!, { language: locale, voice: voice?.identifier, rate: 0.9 * rate, pitch: 1.05, onDone: () => resolve(), onStopped: () => resolve(), onError: () => resolve() });
    });
  }
}

export function stopReading(): void {
  generation++;
  stopPlayer();
  Speech.stop();
}

/**
 * Sprint 24A: reads one of Lum's replies in its language. The server voice
 * (HQ's Azure or Google voice) speaks Lum's saved reply when the language has
 * one; otherwise the device voice tries. The same as the website.
 */
export async function speakReply(opts: { learnerUuid: string; token: string | null; message: string; text: string; language: string }): Promise<void> {
  stopReading();
  const mine = ++generation;
  try {
    const { data } = await request<{ data: { source: 'device' | 'server'; url?: string } }>('GET', `/learners/${opts.learnerUuid}/lum/messages/${opts.message}/speech`, undefined, opts.token);
    if (mine !== generation) return;
    if (data.source === 'server' && data.url) {
      await setAudioModeAsync({ playsInSilentMode: true }).catch(() => undefined);
      const p = createAudioPlayer(data.url);
      player = p;
      p.playbackRate = rate;
      p.play();
      return;
    }
  } catch {
    // Offline or failed: the device voice.
  }
  await deviceReadAloud.speak(opts.text, { language: opts.language });
}

export const VOICE_NAMES: Record<string, string> = { en: 'EN', zu: 'isiZulu', af: 'Afrikaans', xh: 'isiXhosa', st: 'Sesotho' };
