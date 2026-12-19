import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { api, ApiError, messageOf, type LumContext, type LumMessage, type LumReply, type LumStatus } from '../lib/api';
import { speak } from '../lib/speech';
import { Lumi } from './ui';

type WorldKey = keyof typeof worlds;

/** Shrinks a photo to at most 1280 px and under ~300 KB as JPEG before upload (S5-5). */
async function compress(file: File): Promise<Blob> {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, 1280 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d')!.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    for (const q of [0.75, 0.6, 0.45, 0.35]) {
        const blob = await new Promise<Blob | null>((r) => canvas.toBlob(r, 'image/jpeg', q));
        if (blob && (blob.size < 300_000 || q === 0.35)) return blob;
    }
    return file;
}

type Recogniser = { lang: string; interimResults: boolean; onresult: (e: { results: ArrayLike<ArrayLike<{ transcript: string }>> }) => void; onend: () => void; onerror: () => void; start: () => void; stop: () => void };
const recogniserClass = (): (new () => Recogniser) | null => {
    const w = window as unknown as { SpeechRecognition?: new () => Recogniser; webkitSpeechRecognition?: new () => Recogniser };
    return w.SpeechRecognition ?? w.webkitSpeechRecognition ?? null;
};

/**
 * Ask Lumi (Sprint 5C): text, voice (the browser's recogniser; the words are
 * shown before sending) or a photo of the question. Hint first, grounded in
 * the learner's own lessons, never during a test.
 */
export function LumPanel({ learnerUuid, world, language, context, onClose, title }: { learnerUuid: string; world: WorldKey; language: string; context: LumContext; onClose: () => void; title?: string }) {
    const w = worlds[world];
    const little = world === 'little';
    const [status, setStatus] = useState<LumStatus | null>(null);
    const [messages, setMessages] = useState<LumMessage[]>([]);
    const [conversation, setConversation] = useState<string | null>(null);
    const [text, setText] = useState('');
    const [input, setInput] = useState<'text' | 'voice'>('text');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [listening, setListening] = useState(false);
    const [saved, setSaved] = useState(false);
    const recogniser = useRef<Recogniser | null>(null);
    const file = useRef<HTMLInputElement>(null);
    const end = useRef<HTMLDivElement>(null);
    const base = `/api/v1/learners/${learnerUuid}/lum`;

    useEffect(() => {
        api<{ data: LumStatus }>('GET', base).then((r) => setStatus(r.data)).catch((e) => setError(messageOf(e)));
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKey);
        return () => { window.removeEventListener('keydown', onKey); recogniser.current?.stop(); };
    }, [base, onClose]);
    useEffect(() => end.current?.scrollIntoView({ behavior: 'smooth', block: 'end' }), [messages, busy]);

    async function send(body: { text?: string; image?: Blob; input: 'text' | 'voice' | 'photo' }) {
        if (busy) return;
        setBusy(true);
        setError(null);
        try {
            const form = new FormData();
            if (body.text) form.append('text', body.text);
            if (body.image) form.append('image', body.image, 'question.jpg');
            form.append('input', body.input);
            if (conversation) form.append('conversation', conversation);
            Object.entries(context).forEach(([k, v]) => v !== undefined && form.append(`context[${k}]`, typeof v === 'boolean' ? (v ? '1' : '0') : String(v)));
            const r = await api<{ data: LumReply }>('POST', `${base}/messages`, form);
            setConversation(r.data.conversation);
            setMessages((m) => [...m, r.data.question, r.data.reply]);
            setStatus((s) => (s ? { ...s, remaining_today: r.data.remaining_today } : s));
            setText('');
            setInput('text');
            if (little) speak(r.data.reply.text, language);
        } catch (e) {
            if (e instanceof ApiError && (e.status === 423 || e.status === 429)) {
                setStatus((s) => (s ? { ...s, available: false, message: e.message } : s));
            } else setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    function listen() {
        const R = recogniserClass();
        if (!R) return;
        if (listening) { recogniser.current?.stop(); return; }
        const r = new R();
        r.lang = language === 'zu' ? 'zu-ZA' : language === 'af' ? 'af-ZA' : 'en-ZA';
        r.interimResults = true;
        r.onresult = (e) => { setText(Array.from(e.results).map((x) => x[0]?.transcript ?? '').join(' ')); setInput('voice'); };
        r.onend = () => setListening(false);
        r.onerror = () => setListening(false);
        recogniser.current = r;
        setListening(true);
        r.start();
    }

    const canVoice = status?.voice && recogniserClass() !== null;
    const closed = status && !status.available;

    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/30 sm:items-center" role="dialog" aria-modal="true" aria-label="Ask Lumi" onClick={onClose}>
            <div className="flex max-h-[92vh] w-full max-w-xl flex-col bg-white shadow-xl sm:rounded-[28px]" style={{ borderTopLeftRadius: 28, borderTopRightRadius: 28 }} onClick={(e) => e.stopPropagation()}>
                <header className="flex items-center gap-3 border-b p-4" style={{ borderColor: w.colors.border }}>
                    <Lumi size={44} />
                    <div className="flex-1">
                        <h2 className="font-display text-lg font-extrabold">Ask Lumi</h2>
                        <p className="text-xs" style={{ color: w.colors.textMuted }}>{title ?? 'Your learning coach'}{status?.remaining_today != null ? ` · ${status.remaining_today} questions left today` : ''}</p>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Close" className="h-11 w-11 rounded-full text-xl hover:bg-lumora-canvas">×</button>
                </header>

                <div className="flex-1 space-y-3 overflow-y-auto p-4" aria-live="polite">
                    {messages.length === 0 && !closed && (
                        <p className="rounded-2xl p-4" style={{ background: w.colors.accentSoft }}>
                            {context.type === 'item' ? 'Stuck on this question? Tell me what you tried, and I’ll give you a hint.' : little ? 'Hi! Ask me anything about your learning.' : 'Ask about anything in your lessons. You can type, talk or send a photo of the question.'}
                        </p>
                    )}
                    {messages.map((m) => (
                        <div key={m.uuid} className={m.role === 'learner' ? 'flex justify-end' : 'flex'}>
                            <div className="max-w-[85%] whitespace-pre-line rounded-2xl px-4 py-3" style={m.role === 'learner' ? { background: w.colors.primary, color: w.colors.onPrimary } : { background: w.colors.surface, border: `1px solid ${w.colors.border}` }}>
                                {m.input === 'photo' && m.role === 'learner' && <span className="mb-1 block text-xs font-bold opacity-80">📷 Photo</span>}
                                <span className={little && m.role === 'lumi' ? 'text-lg' : ''}>{m.text}</span>
                                {m.role === 'lumi' && (
                                    <span className="mt-2 flex flex-wrap items-center gap-2">
                                        {m.sources.map((s) => <Link key={s.topic} href={`/learn/topics/${s.topic}`} className="rounded-full px-2.5 py-1 text-xs font-bold" style={{ background: w.colors.accentSoft }}>From your lesson: {s.title}</Link>)}
                                        {world !== 'future' && <button type="button" aria-label="Read aloud" onClick={() => speak(m.text, language)} className="text-sm">🔊</button>}
                                    </span>
                                )}
                            </div>
                        </div>
                    ))}
                    {busy && <p className="text-sm" style={{ color: w.colors.textMuted }}>Lumi is thinking…</p>}
                    {closed && <div className="flex items-center gap-3 rounded-2xl p-4" style={{ background: w.colors.accentSoft }}><Lumi size={40} /><p className="font-bold">{status.message}</p></div>}
                    {error && <p role="alert" className="text-sm font-bold text-red-700">{error}</p>}
                    <div ref={end} />
                </div>

                {!closed && (
                    <form className="space-y-2 border-t p-3" style={{ borderColor: w.colors.border }} onSubmit={(e) => { e.preventDefault(); if (text.trim()) void send({ text: text.trim(), input }); }}>
                        {input === 'voice' && text && <p className="text-xs font-bold" style={{ color: w.colors.textMuted }}>Check the words, then send.</p>}
                        <div className="flex items-end gap-2">
                            <textarea value={text} onChange={(e) => setText(e.target.value)} rows={little ? 1 : 2} maxLength={1500} placeholder={listening ? 'Listening…' : 'Type your question'} aria-label="Your question"
                                onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (text.trim()) void send({ text: text.trim(), input }); } }}
                                className="min-h-12 flex-1 resize-none rounded-2xl border px-4 py-3" style={{ borderColor: w.colors.border }} />
                            {canVoice && <button type="button" onClick={listen} aria-label={listening ? 'Stop listening' : 'Ask by voice'} aria-pressed={listening} className={`h-12 w-12 rounded-full text-xl ${listening ? 'animate-pulse' : ''}`} style={{ background: listening ? w.colors.primary : w.colors.accentSoft }}>🎤</button>}
                            <button type="button" onClick={() => file.current?.click()} aria-label="Send a photo of the question" className="h-12 w-12 rounded-full text-xl" style={{ background: w.colors.accentSoft }}>📷</button>
                            <button type="submit" disabled={busy || !text.trim()} className="h-12 rounded-full px-5 font-display font-extrabold disabled:opacity-40" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>Send</button>
                        </div>
                        <input ref={file} type="file" accept="image/*" capture="environment" className="hidden" onChange={async (e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void send({ text: text.trim() || undefined, image: await compress(f), input: 'photo' }); }} />
                        {conversation && !saved && messages.length > 1 && (
                            <button type="button" className="text-xs font-bold underline" style={{ color: w.colors.textMuted }} onClick={() => void api('POST', `${base}/conversations/${conversation}/save`).then(() => setSaved(true))}>
                                Save this chat (photos are deleted within an hour unless saved)
                            </button>
                        )}
                        {saved && <p className="text-xs" style={{ color: w.colors.textMuted }}>Saved for 12 months.</p>}
                    </form>
                )}
            </div>
        </div>
    );
}
