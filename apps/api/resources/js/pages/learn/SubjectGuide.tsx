import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type SubjectCombo, type SubjectComboResult, type SubjectGuideOptions } from '../../lib/api';
import { useLocale, useT } from '../../lib/i18n';

const BLANK: SubjectCombo = { maths: 'MATH', electives: ['', '', ''] };

/**
 * The Grade 9 subject-choice guide (Sprint 14B), the same as the app: up to
 * three FET combinations, compared against the learner's own careers, with
 * plain warnings. Guidance, not a decision.
 */
export default function SubjectGuide({ learner }: LearnPageProps) {
    const t = useT();
    const locale = useLocale();
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [options, setOptions] = useState<SubjectGuideOptions | null>(null);
    const [careers, setCareers] = useState<string[]>([]);
    const [combos, setCombos] = useState<SubjectCombo[]>([{ maths: 'MATH', electives: ['PHYS_SCI', 'LIFE_SCI', ''] }, { maths: 'MATH_LIT', electives: ['', '', ''] }]);
    const [results, setResults] = useState<SubjectComboResult[] | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        void api<{ data: SubjectGuideOptions }>('GET', `${base}/subject-guide?lang=${locale}`).then((r) => { setOptions(r.data); setCareers(r.data.careers.map((c) => c.slug)); });
    }, [base, locale]);

    const name = (code: string) => options?.maths.concat(options.electives).find((s) => s.code === code)?.name ?? code;
    const update = (i: number, next: SubjectCombo) => { setCombos(combos.map((c, j) => (j === i ? next : c))); setResults(null); };
    const compare = async () => {
        setError(null);
        if (combos.some((c) => new Set(c.electives.filter(Boolean)).size !== 3)) { setError(t('sg.threeDifferent')); return; }
        try {
            const r = await api<{ data: { combos: SubjectComboResult[] } }>('POST', `${base}/subject-guide/compare?lang=${locale}`, { combos, careers });
            setResults(r.data.combos);
        } catch (e) {
            setError(e instanceof Error ? e.message : String(e));
        }
    };
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const tone = { open: '#1F7A4D', partly: w.colors.accentText, closed: '#A23B3B' } as const;

    return (
        <LearnLayout title={t('sg.title')} active="explore">
            <Link href="/learn/careers" className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('careers.all')}</Link>
            <h1 className="mt-3 font-display text-3xl font-extrabold">{t('sg.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('sg.intro')}</p>
            <p className="mt-1 max-w-3xl text-sm font-bold">{t('sg.guidance')}</p>
            {options && (
                <div className="mt-5 space-y-5">
                    <section className="space-y-2 border p-4" style={box}>
                        <h2 className="font-display text-xl font-extrabold">{t('sg.careers')}</h2>
                        <p className="text-sm" style={{ color: w.colors.textMuted }}>{options.careers.length ? t('sg.careersHelp') : t('sg.noCareers')}</p>
                        <div className="flex flex-wrap gap-2">
                            {options.careers.map((c) => {
                                const on = careers.includes(c.slug);
                                return (
                                    <button key={c.slug} type="button" aria-pressed={on} onClick={() => { setCareers(on ? careers.filter((x) => x !== c.slug) : [...careers, c.slug]); setResults(null); }}
                                        className="rounded-full border px-3 py-1 text-sm font-bold" style={{ borderColor: on ? w.colors.primary : w.colors.border, background: on ? w.colors.accentSoft : w.colors.surface }}>
                                        {c.icon} {c.name}{c.why === 'saved' ? ' ★' : ''}
                                    </button>
                                );
                            })}
                        </div>
                    </section>

                    <div className="grid gap-4 lg:grid-cols-3">
                        {combos.map((combo, i) => {
                            const res = results?.[i];
                            return (
                                <section key={i} className="space-y-3 border p-4" style={box}>
                                    <div className="flex items-center justify-between">
                                        <h2 className="font-display text-lg font-extrabold">{t('sg.option', { n: i + 1 })}</h2>
                                        {combos.length > 1 && <button type="button" className="text-sm underline" onClick={() => { setCombos(combos.filter((_, j) => j !== i)); setResults(null); }}>{t('sg.remove')}</button>}
                                    </div>
                                    <fieldset>
                                        <legend className="text-sm font-bold">{t('sg.maths')}</legend>
                                        <div className="mt-1 flex flex-wrap gap-1">
                                            {options.maths.map((m) => (
                                                <button key={m.code} type="button" aria-pressed={combo.maths === m.code} onClick={() => update(i, { ...combo, maths: m.code })}
                                                    className="rounded-full border px-3 py-1 text-sm font-bold" style={{ borderColor: combo.maths === m.code ? w.colors.primary : w.colors.border, background: combo.maths === m.code ? w.colors.accentSoft : w.colors.surface }}>{m.name}</button>
                                            ))}
                                        </div>
                                    </fieldset>
                                    {combo.electives.map((e, k) => (
                                        <label key={k} className="block text-sm font-bold">{t('sg.elective', { n: k + 1 })}
                                            <select value={e} onChange={(ev) => update(i, { ...combo, electives: combo.electives.map((x, m) => (m === k ? ev.target.value : x)) })}
                                                className="mt-1 block w-full rounded-xl border px-2 py-2 font-normal" style={{ borderColor: w.colors.border }}>
                                                <option value="">{t('sg.pick')}</option>
                                                {options.electives.filter((s) => s.code === e || !combo.electives.includes(s.code)).map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}
                                            </select>
                                        </label>
                                    ))}
                                    {res && (
                                        <div className="space-y-2 border-t pt-3" style={{ borderColor: w.colors.border }} aria-live="polite">
                                            <p className="font-display text-lg font-extrabold">{t('sg.keeps', { n: res.open, total: res.careers.length })}</p>
                                            {res.warnings.map((k) => <p key={k} className="rounded-xl p-2 text-sm font-semibold" style={{ background: w.colors.accentSoft }}>⚠️ {t(`sg.warn.${k}`)}</p>)}
                                            <ul className="space-y-2">
                                                {res.careers.map((c) => (
                                                    <li key={c.slug} className="text-sm">
                                                        <span className="font-bold">{c.name}</span> · <span className="font-bold" style={{ color: tone[c.status] }}>{t(`sg.status.${c.status}`)}</span>
                                                        {c.missing.length > 0 && <span className="block">{t('sg.needs', { subjects: c.missing.join(', ') })}</span>}
                                                        {c.partly.length > 0 && <span className="block">{t('sg.partly', { subjects: c.partly.join(', ') })}</span>}
                                                        {c.helpful.length > 0 && <span className="block" style={{ color: w.colors.textMuted }}>{t('sg.helps', { subjects: c.helpful.join(', ') })}</span>}
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                    {!res && combo.electives.some(Boolean) && <p className="text-xs" style={{ color: w.colors.textMuted }}>{[combo.maths, ...combo.electives.filter(Boolean)].map(name).join(' · ')}</p>}
                                </section>
                            );
                        })}
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        {combos.length < 3 && <button type="button" className="rounded-2xl border px-4 py-2 font-bold" style={{ borderColor: w.colors.border }} onClick={() => { setCombos([...combos, BLANK]); setResults(null); }}>+ {t('sg.add')}</button>}
                        <button type="button" disabled={careers.length === 0} onClick={() => void compare()} className="rounded-2xl px-5 py-2 font-bold disabled:opacity-50" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('sg.compare')}</button>
                        {error && <span role="alert" className="text-sm font-bold" style={{ color: w.colors.accentText }}>{error}</span>}
                    </div>
                </div>
            )}
        </LearnLayout>
    );
}
