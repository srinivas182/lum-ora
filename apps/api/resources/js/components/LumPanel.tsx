import { Link } from '@inertiajs/react';
import { speakable } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { api, ApiError, messageOf, type LumContext, type LumMessage, type LumReply, type LumStatus, type LumTool } from '../lib/api';
import { BROWSER_RECOGNISES, speak, speakReply, stopReading, VOICE_LOCALE, VOICE_NAMES } from '../lib/speech';
import { RichText } from './RichText';
import { Lumi } from './ui';
import { tr } from '../lib/i18n';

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

const TOOLS = (): { key: LumTool; label: string; ask: string }[] => [
    { key: 'summarise', label: tr('ui.summarise-this-lesson'), ask: tr('ui.summarise-this-lesson-for-me') },
    { key: 'quiz', label: 'Quiz me', ask: tr('ui.quiz-me-on-this-topic') },
    { key: 'explain_differently', label: tr('ui.explain-differently'), ask: tr('ui.explain-this-in-a-different-way') },
    { key: 'flashcards', label: tr('ui.make-flashcards'), ask: tr('ui.make-flashcards-for-this-topic') },
];
const REASONS = (): { key: string; label: string }[] => [
    { key: 'wrong', label: tr('ui.something-is-wrong') }, { key: 'confusing', label: tr('ui.confusing') }, { key: 'too_long', label: tr('ui.too-long') }, { key: 'not_helpful', label: tr('ui.not-helpful') }, { key: 'unkind', label: tr('ui.not-kind') },
];

/**
 * Lum AI chat (Sprints 5C and 6A), one design per world:
 * - Sunny Clay: Lumi always talks; the child taps a picture answer or speaks; no typing needed.
 * - Sunrise Trail: guided chat with suggested questions and the lesson card beside it.
 * - The Studio: full panel with study tools and formatting.
 * Every reply has passed the safety, maths and answer checks before any of it is shown; it is then
 * revealed word by word, and Stop ends it at once.
 */
export function LumPanel({ learnerUuid, world, language, voiceLanguage, context, onClose, title, lesson, explain }: {
    learnerUuid: string; world: WorldKey; language: string; voiceLanguage?: string | null; context: LumContext; onClose: () => void; title?: string;
    /** "Explain this" (Sprint 6B): open straight into an explanation of this question, or of the learner's own answer. */
    explain?: { item: string; response: unknown | null };
    /** The lesson card shown beside the chat (Sunrise Trail and The Studio on wide screens). */
    lesson?: { title: string; text: string; href: string } | null;
}) {
    const w = worlds[world];
    const little = world === 'little';
    const studio = world === 'future';
    const [status, setStatus] = useState<LumStatus | null>(null);
    const [messages, setMessages] = useState<LumMessage[]>([]);
    const [reveal, setReveal] = useState<{ uuid: string; words: number } | null>(null);
    const [conversation, setConversation] = useState<string | null>(null);
    const [text, setText] = useState('');
    const [input, setInput] = useState<'text' | 'voice'>('text');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [listening, setListening] = useState(false);
    const [saved, setSaved] = useState(false);
    const [reasonFor, setReasonFor] = useState<string | null>(null);
    const [typing, setTyping] = useState(!little);
    const [asked, setAsked] = useState(false);
    const [handoff, setHandoff] = useState<{ summary: string; subject: string | null } | null>(null);
    // English ⇄ isiZulu per chat (6B); starts in isiZulu for learners whose home language it is.
    // Sprint 24A: the learner's chosen voice language joins English and isiZulu.
    const [lang, setLang] = useState<string>(voiceLanguage ?? (language === 'zu' ? 'zu' : 'en'));
    const langs = ['en', 'zu', ...(voiceLanguage && !['en', 'zu'].includes(voiceLanguage) ? [voiceLanguage] : [])];
    const recorder = useRef<MediaRecorder | null>(null);
    const lastExplain = useRef(explain ?? null);
    const closeRef = useRef(onClose);
    closeRef.current = onClose;
    const pending = useRef(0);
    const recogniser = useRef<Recogniser | null>(null);
    const file = useRef<HTMLInputElement>(null);
    const end = useRef<HTMLDivElement>(null);
    const base = `/api/v1/learners/${learnerUuid}/lum`;
    const hasTopic = context.type !== 'free';

    useEffect(() => {
        api<{ data: LumStatus }>('GET', base).then((r) => {
            setStatus(r.data);
            if (explain && r.data.available) void explainNow(explain, lang);
        }).catch((e) => setError(messageOf(e)));
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && closeRef.current();
        window.addEventListener('keydown', onKey);
        return () => { window.removeEventListener('keydown', onKey); recogniser.current?.stop(); stopReading(); };
        // Runs once per open panel: the parent's onClose changes every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [base]);
    useEffect(() => end.current?.scrollIntoView({ behavior: 'smooth', block: 'end' }), [messages, busy, reveal]);

    // Word-by-word reveal of a checked reply; Stop shows what is there and ends it.
    useEffect(() => {
        if (!reveal) return;
        const msg = messages.find((m) => m.uuid === reveal.uuid);
        const total = msg ? msg.text.split(/(\s+)/).length : 0;
        if (reveal.words >= total) { setReveal(null); return; }
        const t = window.setTimeout(() => setReveal((r) => (r ? { ...r, words: r.words + 3 } : r)), 35);
        return () => window.clearTimeout(t);
    }, [reveal, messages]);

    function stop() {
        pending.current++;
        setBusy(false);
        setReveal(null);
        stopReading();
    }

    async function send(body: { text?: string; image?: Blob; input: 'text' | 'voice' | 'photo'; tool?: LumTool }) {
        if (busy) return;
        const ticket = ++pending.current;
        setBusy(true);
        setError(null);
        try {
            const form = new FormData();
            if (body.text) form.append('text', body.text);
            if (body.image) form.append('image', body.image, 'question.jpg');
            form.append('input', body.input);
            if (conversation) form.append('conversation', conversation);
            Object.entries({ ...context, tool: body.tool, language: lang }).forEach(([k, v]) => v !== undefined && form.append(`context[${k}]`, typeof v === 'boolean' ? (v ? '1' : '0') : String(v)));
            const r = await api<{ data: LumReply }>('POST', `${base}/messages`, form);
            if (ticket !== pending.current) return; // stopped while waiting
            setConversation(r.data.conversation);
            setMessages((m) => [...m, r.data.question, r.data.reply]);
            setReveal({ uuid: r.data.reply.uuid, words: 0 });
            setStatus((s) => (s ? { ...s, remaining_today: r.data.remaining_today } : s));
            setText('');
            setInput('text');
            if (little) void speakReply(learnerUuid, r.data.reply.uuid, speakable(r.data.reply.text), lang);
        } catch (e) {
            if (ticket !== pending.current) return;
            if (e instanceof ApiError && (e.status === 423 || e.status === 429)) setStatus((s) => (s ? { ...s, available: false, message: e.message } : s));
            else setError(messageOf(e));
        } finally {
            if (ticket === pending.current) setBusy(false);
        }
    }

    async function explainNow(what: { item: string; response: unknown | null }, inLanguage: string) {
        lastExplain.current = what;
        const ticket = ++pending.current;
        setBusy(true);
        setError(null);
        try {
            const r = await api<{ data: LumReply }>('POST', `${base}/explain`, { item: what.item, response: what.response, language: inLanguage, conversation });
            if (ticket !== pending.current) return;
            setConversation(r.data.conversation);
            setMessages((m) => [...m, r.data.question, r.data.reply]);
            setReveal({ uuid: r.data.reply.uuid, words: 0 });
            setStatus((s) => (s ? { ...s, remaining_today: r.data.remaining_today } : s));
            if (little) void speakReply(learnerUuid, r.data.reply.uuid, speakable(r.data.reply.text), inLanguage);
        } catch (e) {
            if (ticket !== pending.current) return;
            if (e instanceof ApiError && (e.status === 423 || e.status === 429)) setStatus((s) => (s ? { ...s, available: false, message: e.message } : s));
            else setError(messageOf(e));
        } finally {
            if (ticket === pending.current) setBusy(false);
        }
    }

    function switchLanguage(next: string) {
        if (next === lang) return;
        setLang(next);
        // Re-explain the last explanation in the other language.
        const last = [...messages].reverse().find((m) => m.role === 'lumi');
        if (lastExplain.current && last && !busy) void explainNow(lastExplain.current, next);
    }

    async function reportWording(m: LumMessage) {
        setMessages((all) => all.map((x) => (x.uuid === m.uuid ? { ...x, withdrawn: true } : x)));
        await api('POST', `${base}/messages/${m.uuid}/report`, {}).catch(() => undefined);
        void send({ text: lang === 'zu' ? 'Ngicela usho lokho ngenye indlela.' : 'Can you say that another way?', input: 'text' });
    }

    function listen() {
        const R = recogniserClass();
        if (!BROWSER_RECOGNISES.includes(lang) || !R) { void record(); return; }
        if (listening) { recogniser.current?.stop(); return; }
        const r = new R();
        r.lang = VOICE_LOCALE[lang] ?? 'en-ZA';
        r.interimResults = true;
        r.onresult = (e) => { setText(Array.from(e.results).map((x) => x[0]?.transcript ?? '').join(' ')); setInput('voice'); setTyping(true); };
        r.onend = () => setListening(false);
        r.onerror = () => setListening(false);
        recogniser.current = r;
        setListening(true);
        r.start();
    }

    /** Sprint 24A: languages the browser can't recognise are recorded (Opus) and transcribed on the server. */
    async function record() {
        if (recorder.current) { recorder.current.stop(); return; }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const chunks: Blob[] = [];
            const r = new MediaRecorder(stream, { mimeType: 'audio/webm;codecs=opus' });
            r.ondataavailable = (e) => chunks.push(e.data);
            r.onstop = async () => {
                stream.getTracks().forEach((t) => t.stop());
                recorder.current = null;
                setListening(false);
                const form = new FormData();
                form.append('audio', new Blob(chunks, { type: 'audio/webm' }), 'question.webm');
                form.append('format', 'webm');
                form.append('language', lang);
                try {
                    const t = (await api<{ data: { text: string } }>('POST', `${base}/transcribe`, form)).data.text;
                    if (t) { setText(t); setInput('voice'); setTyping(true); }
                } catch (e) { setError(messageOf(e)); }
            };
            recorder.current = r;
            setListening(true);
            r.start();
            window.setTimeout(() => { if (r.state === 'recording') r.stop(); }, 15000);
        } catch (e) { setError(messageOf(e)); }
    }

    async function rate(m: LumMessage, feedback: 'up' | 'down', reason?: string) {
        setMessages((all) => all.map((x) => (x.uuid === m.uuid ? { ...x, feedback } : x)));
        setReasonFor(feedback === 'down' && !reason ? m.uuid : null);
        await api('POST', `${base}/messages/${m.uuid}/feedback`, { feedback, reason }).catch(() => undefined);
    }

    const canVoice = !!status?.voice && (BROWSER_RECOGNISES.includes(lang) ? recogniserClass() !== null : typeof MediaRecorder !== 'undefined');
    const closed = status && !status.available;
    const chips = little ? [] : [
        ...(context.type === 'item' && context.finished ? [tr('ui.why-is-my-answer-wrong')] : []),
        ...(context.type === 'item' ? [tr('ui.give-me-a-hint')] : []),
        ...(hasTopic ? [tr('ui.explain-it-another-way'), tr('ui.show-me-an-example')] : [tr('ui.what-should-i-learn-next')]),
    ];
    const lastLumi = [...messages].reverse().find((m) => m.role === 'lumi');
    const shown = (m: LumMessage) => (reveal?.uuid === m.uuid ? m.text.split(/(\s+)/).slice(0, reveal.words).join('') : m.text);

    const chat = (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="flex-1 space-y-3 overflow-y-auto p-4" aria-live="polite">
                <p className="text-center text-xs" style={{ color: w.colors.textMuted }}>{studio ? tr('ui.your-chats-with-lumi-are-private') : tr('ui.your-grownup-can-see-these-chats')}</p>
                {messages.length === 0 && !closed && (
                    <div className={`rounded-2xl p-4 ${little ? 'text-xl font-bold' : ''}`} style={{ background: w.colors.accentSoft }}>
                        {context.type === 'item' ? tr('ui.stuck-on-this-question-tell-me') : little ? tr('ui.hi-tap-the-mic-and-ask') : tr('ui.ask-about-anything-in-your-lessons')}
                    </div>
                )}
                {messages.map((m) => (
                    <div key={m.uuid} className={m.role === 'learner' ? 'flex justify-end' : 'flex flex-col items-start gap-2'}>
                        <div className="max-w-[88%] rounded-2xl px-4 py-3" style={m.role === 'learner' ? { background: w.colors.primary, color: w.colors.onPrimary } : { background: w.colors.surface, border: `1px solid ${w.colors.border}` }}>
                            {m.input === 'photo' && m.role === 'learner' && <span className="mb-1 block text-xs font-bold opacity-80">📷 Photo</span>}
                            {m.withdrawn ? <span className="text-sm italic opacity-70">{tr('ui.thanks-for-telling-us-lumi-will')}</span>
                                : m.role === 'lumi' && !little
                                ? <RichText text={shown(m)} maths={studio} className={studio ? 'text-[15px]' : ''} />
                                : <span className={`whitespace-pre-line ${little && m.role === 'lumi' ? 'text-xl' : ''}`}>{shown(m)}</span>}
                            {m.role === 'lumi' && reveal?.uuid !== m.uuid && !m.withdrawn && (
                                <span className="mt-2 flex flex-wrap items-center gap-2">
                                    {m.sources.map((s) => <Link key={s.topic} href={`/learn/topics/${s.topic}`} className="rounded-full px-2.5 py-1 text-xs font-bold" style={{ background: w.colors.accentSoft }}>{tr('ui.from-your-lesson', { title: s.title })}</Link>)}
                                    <button type="button" aria-label={tr('ui.read-aloud')} onClick={() => void speakReply(learnerUuid, m.uuid, speakable(m.text), m.language ?? 'en')} className="h-8 w-8 rounded-full text-sm hover:bg-black/5">🔊</button>
                                    {!little && <>
                                        <button type="button" aria-label={tr('ui.helpful')} aria-pressed={m.feedback === 'up'} onClick={() => void rate(m, 'up')} className={`h-8 w-8 rounded-full text-sm hover:bg-black/5 ${m.feedback === 'up' ? 'bg-black/10' : ''}`}>👍</button>
                                        <button type="button" aria-label={tr('ui.not-helpful')} aria-pressed={m.feedback === 'down'} onClick={() => void rate(m, 'down')} className={`h-8 w-8 rounded-full text-sm hover:bg-black/5 ${m.feedback === 'down' ? 'bg-black/10' : ''}`}>👎</button>
                                        <button type="button" onClick={() => void reportWording(m)} className="text-xs font-bold underline opacity-70">{tr('ui.report-wording')}</button>
                                    </>}
                                </span>
                            )}
                            {reasonFor === m.uuid && (
                                <span className="mt-2 flex flex-wrap gap-1.5" role="group" aria-label={tr('ui.what-was-wrong')}>
                                    {REASONS().map((r) => <button key={r.key} type="button" onClick={() => void rate(m, 'down', r.key)} className="rounded-full border px-2.5 py-1 text-xs font-bold" style={{ borderColor: w.colors.border }}>{r.label}</button>)}
                                </span>
                            )}
                        </div>
                        {little && m.uuid === lastLumi?.uuid && reveal === null && (m.choices?.length ?? 0) > 0 && (
                            <div className="flex flex-wrap gap-3" role="group" aria-label={tr('ui.tap-an-answer')}>
                                {m.choices!.map((c) => (
                                    <button key={c.text} type="button" disabled={busy} onClick={() => { speak(c.text, language); void send({ text: c.text, input: 'text' }); }}
                                        className="flex min-h-16 items-center gap-2 rounded-3xl border-2 px-5 py-3 font-display text-xl font-extrabold" style={{ borderColor: w.colors.primary, background: w.colors.surface }}>
                                        <span aria-hidden className="text-3xl">{c.emoji}</span>{c.text}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                ))}
                {busy && <p className="flex items-center gap-2 text-sm" style={{ color: w.colors.textMuted }}><span className="motion-safe:animate-pulse">{tr('ui.lumi-is-thinking')}</span></p>}
                {closed && (
                    <div className="space-y-3 rounded-2xl p-4" style={{ background: w.colors.accentSoft }}>
                        <div className="flex items-center gap-3"><Lumi size={40} /><p className="font-bold">{status.message}</p></div>
                        {status.reason === 'plan' && studio && (asked
                            ? <p className="text-sm font-bold">{tr('ui.asked-your-grownup-will-see-it')}</p>
                            : <button type="button" onClick={() => void api('POST', `/api/v1/learners/${learnerUuid}/approvals`, { kind: 'plan', plan: 'premium', note: tr('ui.premium-note') }).then(() => setAsked(true)).catch((e) => setError(messageOf(e)))}
                                className="rounded-full px-4 py-2 font-display font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{tr('ui.ask-my-grownup-for-premium')}</button>)}
                    </div>
                )}
                {error && <p role="alert" className="text-sm font-bold text-red-700">{error}</p>}
                <div ref={end} />
            </div>

            {!closed && (
                <div className="space-y-2 border-t p-3" style={{ borderColor: w.colors.border }}>
                    {chips.length > 0 && !busy && (
                        <div className="flex flex-wrap gap-2" role="group" aria-label={tr('ui.suggested-questions')}>
                            {chips.map((c) => <button key={c} type="button" onClick={() => void send({ text: c, input: 'text' })} className="rounded-full border px-3 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.border }}>{c}</button>)}
                        </div>
                    )}
                    {studio && hasTopic && !busy && (
                        <div className="flex flex-wrap gap-2" role="group" aria-label={tr('ui.study-tools')}>
                            {TOOLS().map((t) => <button key={t.key} type="button" onClick={() => void send({ text: t.ask, input: 'text', tool: t.key })} className="rounded-lg px-3 py-1.5 text-sm font-bold" style={{ background: w.colors.accentSoft }}>{t.label}</button>)}
                        </div>
                    )}
                    {little && !typing ? (
                        <div className="flex items-center justify-center gap-4">
                            {canVoice && (
                                <button type="button" onClick={listen} aria-label={listening ? tr('ui.stop-listening') : tr('ui.talk-to-lumi')} aria-pressed={listening}
                                    className={`h-20 w-20 rounded-full text-4xl shadow ${listening ? 'motion-safe:animate-pulse' : ''}`} style={{ background: listening ? w.colors.primary : w.colors.accentSoft }}>🎤</button>
                            )}
                            <button type="button" onClick={() => file.current?.click()} aria-label={tr('ui.show-lumi-a-photo')} className="h-16 w-16 rounded-full text-3xl" style={{ background: w.colors.accentSoft }}>📷</button>
                            {busy ? <button type="button" onClick={stop} className="h-16 rounded-full px-5 font-display text-lg font-extrabold" style={{ background: w.colors.surface, border: `2px solid ${w.colors.border}` }}>{tr('ui.stop')}</button>
                                : <button type="button" onClick={() => setTyping(true)} className="text-sm font-bold underline" style={{ color: w.colors.textMuted }}>{tr('ui.a-grownup-can-type')}</button>}
                        </div>
                    ) : (
                        <form className="space-y-2" onSubmit={(e) => { e.preventDefault(); if (text.trim()) void send({ text: text.trim(), input }); }}>
                            {input === 'voice' && text && <p className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{tr('ui.check-the-words-then-send')}</p>}
                            <div className="flex items-end gap-2">
                                <textarea value={text} onChange={(e) => setText(e.target.value)} rows={studio ? 2 : 1} maxLength={1500} placeholder={listening ? tr('ui.listening') : tr('ui.type-your-question')} aria-label={tr('ui.your-question')}
                                    onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (text.trim()) void send({ text: text.trim(), input }); } }}
                                    className="min-h-12 flex-1 resize-none rounded-2xl border px-4 py-3" style={{ borderColor: w.colors.border }} />
                                {canVoice && <button type="button" onClick={listen} aria-label={listening ? tr('ui.stop-listening') : tr('ui.ask-by-voice')} aria-pressed={listening} className={`h-12 w-12 rounded-full text-xl ${listening ? 'motion-safe:animate-pulse' : ''}`} style={{ background: listening ? w.colors.primary : w.colors.accentSoft }}>🎤</button>}
                                <button type="button" onClick={() => file.current?.click()} aria-label={tr('ui.send-a-photo-of-the-question')} className="h-12 w-12 rounded-full text-xl" style={{ background: w.colors.accentSoft }}>📷</button>
                                {busy || reveal
                                    ? <button type="button" onClick={stop} className="h-12 rounded-full border-2 px-5 font-display font-extrabold" style={{ borderColor: w.colors.border }}>{tr('ui.stop')}</button>
                                    : <button type="submit" disabled={!text.trim()} className="h-12 rounded-full px-5 font-display font-extrabold disabled:opacity-40" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{tr('ui.send')}</button>}
                            </div>
                        </form>
                    )}
                    <input ref={file} type="file" accept="image/*" capture="environment" className="hidden" onChange={async (e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void send({ text: text.trim() || undefined, image: await compress(f), input: 'photo' }); }} />
                    {conversation && !saved && messages.length > 1 && !little && (
                        <button type="button" className="text-xs font-bold underline" style={{ color: w.colors.textMuted }} onClick={() => void api('POST', `${base}/conversations/${conversation}/save`).then(() => setSaved(true))}>
                            {tr('ui.save-this-chat-photos-are-deleted')}
                        </button>
                    )}
                    {saved && <p className="text-xs" style={{ color: w.colors.textMuted }}>{tr('ui.saved-for-12-months')}</p>}
                    {conversation && messages.length > 1 && !little && handoff === null && (
                        <button type="button" className="text-xs font-bold underline" style={{ color: w.colors.textMuted }}
                            onClick={() => void api<{ data: { summary: string; subject: string | null } }>('POST', `${base}/conversations/${conversation}/ask-teacher`).then((r) => setHandoff(r.data)).catch((e) => setError(messageOf(e)))}>
                            {tr('room.askTeacher')}
                        </button>
                    )}
                    {handoff && (
                        <div className="space-y-2 rounded-2xl p-3" style={{ background: w.colors.backgroundAlt }}>
                            <p className="font-bold">{tr('room.handoffTitle')}</p>
                            <p className="text-xs" style={{ color: w.colors.textMuted }}>{tr('room.handoffBody')}</p>
                            <textarea value={handoff.summary} onChange={(e) => setHandoff({ ...handoff, summary: e.target.value })} maxLength={1500} rows={4} aria-label={tr('room.handoffTitle')} className="w-full rounded-xl border p-2 text-sm" style={{ borderColor: w.colors.border }} />
                            <button type="button" disabled={handoff.summary.trim().length < 10} className="rounded-full px-4 py-2 text-sm font-bold disabled:opacity-40" style={{ background: w.colors.primary, color: w.colors.onPrimary }}
                                onClick={() => { try { sessionStorage.setItem('lumora.handoff', JSON.stringify({ summary: handoff.summary.trim(), subject: handoff.subject })); } catch { /* storage unavailable */ } window.location.href = '/learn/teachers'; }}>
                                {tr('room.handoffUse')}
                            </button>
                        </div>
                    )}
                </div>
            )}
        </div>
    );

    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/30 sm:items-center" role="dialog" aria-modal="true" aria-label={tr('ui.ask-lumi')} onClick={onClose}>
            <div className={`flex max-h-[92vh] w-full flex-col bg-white shadow-xl sm:rounded-[28px] ${lesson && !little ? 'max-w-4xl' : 'max-w-xl'} ${studio ? 'sm:h-[86vh]' : ''}`} style={{ borderTopLeftRadius: 28, borderTopRightRadius: 28 }} onClick={(e) => e.stopPropagation()}>
                <header className="flex items-center gap-3 border-b p-4" style={{ borderColor: w.colors.border }}>
                    <Lumi size={little ? 56 : 44} />
                    <div className="flex-1">
                        <h2 className="font-display text-lg font-extrabold">{little ? tr('ui.talk-to-lumi') : tr('ui.ask-lumi')}</h2>
                        <p className="text-xs" style={{ color: w.colors.textMuted }}>{title ?? tr('ui.your-learning-coach')}{status?.remaining_today != null && !little ? ` · ${status.remaining_today} questions left today` : ''}</p>
                    </div>
                    <div className="flex rounded-full border p-0.5 text-xs font-bold" role="radiogroup" aria-label={tr('ui.language')} style={{ borderColor: w.colors.border }}>
                        {langs.map((l) => (
                            <button key={l} type="button" role="radio" aria-checked={lang === l} onClick={() => switchLanguage(l)} className="rounded-full px-2.5 py-1.5"
                                style={lang === l ? { background: w.colors.primary, color: w.colors.onPrimary } : undefined}>{VOICE_NAMES[l] ?? l}</button>
                        ))}
                    </div>
                    <button type="button" onClick={onClose} aria-label={tr('strengths.close')} className="h-11 w-11 rounded-full text-xl hover:bg-lumora-canvas">×</button>
                </header>
                {lesson && !little ? (
                    <div className="flex min-h-0 flex-1 flex-col md:flex-row">
                        <aside className="border-b p-4 md:w-72 md:shrink-0 md:overflow-y-auto md:border-b-0 md:border-r" style={{ borderColor: w.colors.border, background: w.colors.surface }} aria-label={tr('ui.your-lesson')}>
                            <p className="text-xs font-bold uppercase tracking-wide" style={{ color: w.colors.textMuted }}>{tr('ui.your-lesson')}</p>
                            <h3 className="mt-1 font-display text-lg font-extrabold">{lesson.title}</h3>
                            <p className="mt-2 line-clamp-4 text-sm md:line-clamp-none">{lesson.text}</p>
                            <Link href={lesson.href} className="mt-2 inline-block text-sm font-bold underline">{tr('ui.open-the-lesson')}</Link>
                        </aside>
                        {chat}
                    </div>
                ) : chat}
            </div>
        </div>
    );
}
