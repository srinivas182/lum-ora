import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { readContent, sentences, setSpeechRate, speechRate, SPEEDS, stopReading } from '../lib/speech';
import { tr } from '../lib/i18n';

/**
 * Read-aloud with the sentence being read highlighted (Sprint 4D), for an
 * explanation's paragraphs or any list of parts. Rising and Studio get a
 * speed control; Little Builders get the button big.
 */
export function ReadAlong({ learnerUuid, item, parts, language, world }: { learnerUuid: string; item: string; parts: { part: string; text: string }[]; language: string; world: WorldKey }) {
    const w = worlds[world];
    const [active, setActive] = useState<{ part: number; sentence: number } | null>(null);
    const [rate, setRate] = useState(1);
    useEffect(() => { setRate(speechRate()); return () => stopReading(); }, []);

    async function play() {
        if (active) { stopReading(); setActive(null); return; }
        for (let p = 0; p < parts.length; p++) {
            setActive({ part: p, sentence: 0 });
            await readContent({ learnerUuid, item, part: parts[p]!.part, text: parts[p]!.text, language, onSentence: (s) => setActive({ part: p, sentence: s }) });
        }
        setActive(null);
    }

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center gap-2">
                <button type="button" onClick={() => void play()} aria-pressed={!!active} className={`rounded-full border px-4 font-bold ${world === 'little' ? 'py-3 text-lg' : 'py-2'}`} style={{ borderColor: w.colors.border }}>
                    {active ? '■ Stop' : '🔊 Read to me'}
                </button>
                {world !== 'little' && (
                    <div role="group" aria-label={tr('ui.reading-speed')} className="flex gap-1">
                        {SPEEDS.map((s) => (
                            <button key={s} type="button" aria-pressed={rate === s} onClick={() => { setRate(s); setSpeechRate(s); }} className="rounded-full border px-2.5 py-1 text-xs font-bold"
                                style={{ borderColor: w.colors.border, background: rate === s ? w.colors.accentSoft : undefined }}>{s === 1 ? '1×' : `${s}×`}</button>
                        ))}
                    </div>
                )}
            </div>
            {parts.map((p, i) => (
                <p key={i} className={world === 'little' ? 'text-xl' : 'text-lg'}>
                    {sentences(p.text).map((s, j) => (
                        <span key={j} className="rounded transition-colors duration-150 motion-reduce:transition-none"
                            style={active?.part === i && (active.sentence === j || active.sentence === -1) ? { background: w.colors.accentSoft, boxShadow: `0 0 0 3px ${w.colors.accentSoft}` } : undefined}>
                            {s}{' '}
                        </span>
                    ))}
                </p>
            ))}
        </div>
    );
}
