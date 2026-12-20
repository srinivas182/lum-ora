import { Link } from '@inertiajs/react';
import { COLOUR_NAMES, SHAPE_NAMES, makeRound, praise, songsForLevel, type GameChoice, type GameKey, type GameQuestion, type Song } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useCallback, useEffect, useRef, useState } from 'react';
import { celebrate } from '../../components/Celebration';
import { ShapeIcon } from '../../components/games/ShapeIcon';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { Lumi } from '../../components/ui';
import { api, type GamePlayReply, type GamesView } from '../../lib/api';
import { useT } from '../../lib/i18n';
import { speak, stopSpeaking } from '../../lib/speech';

/**
 * One early learning game (Sprint 11A), the same as the app: Lumi speaks
 * every question, choices are big pictures, a wrong tap just dims that
 * choice, and a round ends with praise, never a score.
 */
export default function Game({ learner, game }: LearnPageProps & { game: GameKey }) {
    const t = useT();
    const w = worlds[learner.world.key];
    const lang = learner.home_language === 'zu' ? 'zu' : 'en';
    const [level, setLevel] = useState<number | null>(null);
    const [max, setMax] = useState(1);
    useEffect(() => {
        void api<{ data: GamesView }>('GET', `/api/v1/learners/${learner.uuid}/games`).then((r) => { setLevel(r.data.games[game].level); setMax(r.data.games[game].max); }).catch(() => setLevel(1));
    }, [learner.uuid, game]);
    const save = useCallback(async (correct: number, total: number, seconds: number, playedLevel: number) => {
        try {
            const r = await api<{ data: GamePlayReply }>('POST', `/api/v1/learners/${learner.uuid}/games/${game}/plays`, { level: playedLevel, correct, total, seconds, language: lang });
            setLevel(r.data.level);
            celebrate(r.data.celebrate);
        } catch { /* offline or resting: the round still happened for the child */ }
    }, [learner.uuid, game, lang]);

    return (
        <LearnLayout title={t(`games.${game}`)} active="home">
            <div className="flex items-center justify-between gap-3">
                <Link href="/learn/play" className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('games.back')}</Link>
                {level !== null && <span className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{t('games.grownups', { level, max })}</span>}
            </div>
            {level === null ? <p role="status">…</p> : game === 'songs'
                ? <Songs level={level} lang={lang} world={learner.world.key} onDone={(n, s) => void save(n, n, s, level)} />
                : <Round game={game} level={level} lang={lang} world={learner.world.key} onDone={(c, total, s) => void save(c, total, s, level)} />}
        </LearnLayout>
    );
}

function Round({ game: g, level: lv, lang: l, world, onDone }: { game: GameKey; level: number; lang: 'en' | 'zu'; world: WorldKey; onDone: (correct: number, total: number, seconds: number) => void }) {
    const t = useT();
    const w = worlds[world];
    const [seed, setSeed] = useState(() => Math.floor(Math.random() * 1e9));
    const [round, setRound] = useState<GameQuestion[]>(() => makeRound(g, lv, seed, l));
    const [index, setIndex] = useState(0);
    const [wrong, setWrong] = useState<number[]>([]);
    const [right, setRight] = useState<number | null>(null);
    const [correct, setCorrect] = useState(0);
    const [done, setDone] = useState(false);
    const started = useRef(Date.now());
    const q = round[index];

    useEffect(() => { if (q && !done) speak(q.say[l], l); return () => stopSpeaking(); }, [q, done, l]);

    if (done) {
        const p = praise(correct, round.length, seed);
        return (
            <section className="flex flex-col items-center gap-5 border p-8 text-center" style={{ background: w.colors.accentSoft, borderColor: w.colors.border, borderRadius: w.radius.lg }} aria-live="polite">
                <Lumi size={140} mood="celebrating" />
                <p className="font-display text-4xl font-extrabold">{p[l]}</p>
                <button type="button" className="rounded-[28px] px-10 py-5 font-display text-2xl font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}
                    onClick={() => { const s = Math.floor(Math.random() * 1e9); setSeed(s); setRound(makeRound(g, lv, s, l)); setIndex(0); setWrong([]); setRight(null); setCorrect(0); setDone(false); started.current = Date.now(); }}>
                    🔁 {t('games.again')}
                </button>
            </section>
        );
    }
    if (!q) return null;

    const choose = (i: number) => {
        if (right !== null || wrong.includes(i)) return;
        if (i === q.answer) {
            setRight(i);
            const firstTry = wrong.length === 0;
            if (firstTry) setCorrect((c) => c + 1);
            speak(t('games.yes'), l);
            setTimeout(() => {
                setRight(null);
                setWrong([]);
                if (index + 1 >= round.length) {
                    setDone(true);
                    speak(praise(correct + (firstTry ? 1 : 0), round.length, seed)[l], l);
                    onDone(correct + (firstTry ? 1 : 0), round.length, Math.round((Date.now() - started.current) / 1000));
                } else {
                    setIndex(index + 1);
                }
            }, 900);
        } else {
            setWrong([...wrong, i]);
            speak(t('games.tryAnother'), l);
        }
    };

    return (
        <section className="space-y-6" aria-label={t(`games.${g}`)}>
            <div className="flex items-center gap-4 border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                <Lumi size={88} />
                <p className="flex-1 font-display text-2xl font-extrabold" aria-live="polite">{q.say[l]}</p>
                <button type="button" aria-label={t('games.listen')} onClick={() => speak(q.say[l], l)} className="flex h-16 w-16 items-center justify-center rounded-full text-3xl" style={{ background: w.colors.accentSoft }}>🔊</button>
            </div>
            <ol className="flex justify-center gap-2" aria-hidden>{round.map((_, i) => <li key={i} className="h-3 w-3 rounded-full" style={{ background: i < index ? w.colors.primary : w.colors.border }} />)}</ol>
            {q.picture && (
                <div className="flex flex-wrap justify-center gap-3 border p-5 text-5xl" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }} aria-hidden>
                    {Array.from({ length: q.picture.count }, (_, i) => <span key={i}>{q.picture!.emoji}</span>)}
                </div>
            )}
            <div className={`grid gap-4 ${q.choices.length > 3 ? 'grid-cols-2' : `grid-cols-${q.choices.length}`}`} style={{ gridTemplateColumns: `repeat(${q.choices.length > 3 ? 2 : q.choices.length}, minmax(0, 1fr))` }}>
                {q.choices.map((c, i) => (
                    <button key={i} type="button" onClick={() => choose(i)} aria-label={label(c, l)} disabled={wrong.includes(i)}
                        className={`flex min-h-36 items-center justify-center border-4 p-4 font-display text-6xl font-extrabold focus-visible:outline focus-visible:outline-4 ${right === i ? 'motion-safe:animate-bounce' : ''}`}
                        style={{ background: right === i ? '#D3F9D8' : w.colors.surface, borderColor: right === i ? '#30A46C' : w.colors.border, borderRadius: w.radius.lg, opacity: wrong.includes(i) ? 0.3 : 1 }}>
                        <ChoiceView c={c} />
                    </button>
                ))}
            </div>
        </section>
    );
}

function Songs({ level: lv, lang: l, world, onDone }: { level: number; lang: 'en' | 'zu'; world: WorldKey; onDone: (lines: number, seconds: number) => void }) {
    const t = useT();
    const w = worlds[world];
    const [song, setSong] = useState<Song | null>(null);
    const [line, setLine] = useState(0);
    const [taps, setTaps] = useState(0);
    const started = useRef(Date.now());
    useEffect(() => {
        if (!song) return;
        const text = song.lines[line]?.text[l];
        if (!text) return;
        speak(text, l);
        const id = setTimeout(() => {
            if (line + 1 >= song.lines.length) { onDone(song.lines.length, Math.round((Date.now() - started.current) / 1000)); setSong(null); setLine(0); } else setLine(line + 1);
        }, 3500);
        return () => clearTimeout(id);
    }, [song, line, l]);
    if (!song) {
        return (
            <section className="space-y-4">
                <h1 className="font-display text-3xl font-extrabold">{t('games.pickSong')}</h1>
                <div className="grid gap-4 sm:grid-cols-3">
                    {songsForLevel(lv).map((s) => (
                        <button key={s.key} type="button" onClick={() => { started.current = Date.now(); setTaps(0); setSong(s); setLine(0); }} className="flex min-h-40 flex-col items-center justify-center gap-2 border-2 p-5 font-display text-2xl font-extrabold" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                            <span aria-hidden className="text-6xl">🎵</span>{s.title[l]}
                        </button>
                    ))}
                </div>
            </section>
        );
    }
    return (
        <section className="flex flex-col items-center gap-6 text-center" aria-label={song.title[l]}>
            <Lumi size={110} mood="happy" />
            <ol className="space-y-2">
                {song.lines.map((ln, i) => <li key={i} className="font-display text-2xl font-extrabold transition-opacity" style={{ opacity: i === line ? 1 : 0.35, color: i === line ? w.colors.text : w.colors.textMuted }} aria-current={i === line ? 'true' : undefined}>{ln.text[l]}</li>)}
            </ol>
            <p className="font-bold" style={{ color: w.colors.textMuted }}>{t('games.tapBeat')}</p>
            <button type="button" aria-label={t('games.tapBeat')} onClick={() => setTaps(taps + 1)} className="flex h-36 w-36 items-center justify-center rounded-full text-7xl motion-safe:active:scale-95" style={{ background: w.colors.accentSoft }}>🥁</button>
            <span className="sr-only" aria-live="polite">{taps}</span>
        </section>
    );
}

function ChoiceView({ c }: { c: GameChoice }) {
    if (c.kind === 'letter') return <span>{c.text}</span>;
    if (c.kind === 'number') return <span>{c.value}</span>;
    if (c.kind === 'group') return <span className="flex flex-wrap justify-center gap-1 text-3xl">{Array.from({ length: c.count }, (_, i) => <span key={i}>{c.emoji}</span>)}</span>;
    return <ShapeIcon shape={c.shape} colour={c.colour} size={110} />;
}

function label(c: GameChoice, l: 'en' | 'zu'): string {
    if (c.kind === 'letter') return c.text;
    if (c.kind === 'number') return String(c.value);
    if (c.kind === 'group') return `${c.count} ${c.emoji}`;
    return l === 'zu' ? `${SHAPE_NAMES[c.shape].zu} ${COLOUR_NAMES[c.colour].zu}` : `${COLOUR_NAMES[c.colour].en} ${SHAPE_NAMES[c.shape].en}`;
}
