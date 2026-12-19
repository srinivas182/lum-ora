/** Read-aloud on the website (Web Speech API). A nicety: never throws. */
export function speak(text: string, language = 'en'): void {
    try {
        if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();
        const u = new SpeechSynthesisUtterance(text);
        const voices = window.speechSynthesis.getVoices();
        const wanted = language === 'zu' ? ['zu-ZA'] : ['en-ZA', 'en-GB', 'en-US'];
        u.voice = voices.find((v) => wanted.includes(v.lang)) ?? null;
        u.lang = u.voice?.lang ?? wanted[0]!;
        u.rate = 0.92;
        window.speechSynthesis.speak(u);
    } catch {
        // Read-aloud is optional.
    }
}

export function stopSpeaking(): void {
    try {
        window.speechSynthesis?.cancel();
    } catch {
        // ignore
    }
}

/* ---- Sprint 4D: speed, server voices and read-along ---- */

const RATE_KEY = 'lumora.speechRate';
export const SPEEDS = [0.8, 1, 1.2] as const;

export function speechRate(): number {
    try {
        const v = Number(window.localStorage.getItem(RATE_KEY));
        return (SPEEDS as readonly number[]).includes(v) ? v : 1;
    } catch {
        return 1;
    }
}

export function setSpeechRate(rate: number): void {
    try {
        window.localStorage.setItem(RATE_KEY, String(rate));
    } catch {
        // ignore
    }
}

let audio: HTMLAudioElement | null = null;
const deviceOnly = new Set<string>();

/** Splits text into sentences for read-along highlighting. */
export function sentences(text: string): string[] {
    return (text.match(/[^.!?]+[.!?]+["”’)]*\s*|[^.!?]+$/g) ?? [text]).map((s) => s.trim()).filter(Boolean);
}

function deviceSay(text: string, language: string, rate: number): Promise<void> {
    return new Promise((resolve) => {
        try {
            if (!('speechSynthesis' in window)) return resolve();
            const u = new SpeechSynthesisUtterance(text);
            const voices = window.speechSynthesis.getVoices();
            const wanted = language === 'zu' ? ['zu-ZA'] : language === 'af' ? ['af-ZA'] : ['en-ZA', 'en-GB', 'en-US'];
            u.voice = voices.find((v) => wanted.includes(v.lang)) ?? null;
            u.lang = u.voice?.lang ?? wanted[0]!;
            u.rate = 0.92 * rate;
            u.onend = () => resolve();
            u.onerror = () => resolve();
            window.speechSynthesis.speak(u);
        } catch {
            resolve();
        }
    });
}

/**
 * Reads a piece of published content: the server voice when HQ has chosen one
 * for the language (a cached clip), otherwise the device voice. `onSentence`
 * is called with the index of the sentence being read (device voice only;
 * a server clip highlights the whole part).
 */
export async function readContent(opts: { learnerUuid: string; item: string; part: string; text: string; language: string; onSentence?: (i: number) => void }): Promise<void> {
    stopReading();
    const rate = speechRate();
    if (!deviceOnly.has(opts.language)) {
        try {
            const res = await fetch(`/api/v1/learners/${opts.learnerUuid}/speech?item=${encodeURIComponent(opts.item)}&part=${encodeURIComponent(opts.part)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const json = (await res.json()) as { data?: { source: 'device' | 'server'; url?: string } };
            if (json.data?.source === 'server' && json.data.url) {
                opts.onSentence?.(-1);
                audio = new Audio(json.data.url);
                audio.playbackRate = rate;
                await new Promise<void>((resolve) => { audio!.onended = () => resolve(); audio!.onerror = () => resolve(); void audio!.play().catch(() => resolve()); });
                return;
            }
            if (json.data?.source === 'device') deviceOnly.add(opts.language);
        } catch {
            // Fall back to the device voice.
        }
    }
    const parts = sentences(opts.text);
    for (let i = 0; i < parts.length; i++) {
        if (stopped) return;
        opts.onSentence?.(i);
        await deviceSay(parts[i]!, opts.language, rate);
    }
}

let stopped = false;
export function stopReading(): void {
    stopped = true;
    audio?.pause();
    audio = null;
    stopSpeaking();
    queueMicrotask(() => { stopped = false; });
}
