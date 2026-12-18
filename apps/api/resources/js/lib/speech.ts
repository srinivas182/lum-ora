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
