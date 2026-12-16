import * as Speech from 'expo-speech';
import { pickVoice } from '@/lib/logic';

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
