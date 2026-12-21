import { Link } from '@inertiajs/react';
import { nscLevel, requirementText } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type ApsCheck, type ApsProgramme, type ApsReport } from '../../lib/api';
import { useT } from '../../lib/i18n';

interface Row { subject: string; current: string; target: string }

/**
 * "My APS" (Sprint 14A), the same as the app: marks now and aimed for, the
 * APS at each university by its own rule, and verified programmes grouped
 * into meets, close and not yet, each saying exactly what is missing.
 */
export default function Aps({ learner }: LearnPageProps) {
    const t = useT();
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [report, setReport] = useState<ApsReport | null>(null);
    const [rows, setRows] = useState<Row[]>([]);
    const [view, setView] = useState<'now' | 'target'>('now');
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);

    const load = (r: ApsReport) => {
        setReport(r);
        setRows(r.marks.map((m) => ({ subject: m.subject, current: m.current?.toString() ?? '', target: m.target?.toString() ?? '' })));
        if (!r.has_target) setView('now');
    };
    useEffect(() => { void api<{ data: ApsReport }>('GET', `${base}/aps`).then((r) => load(r.data)); }, [base]);

    const num = (v: string) => (v.trim() === '' ? null : Math.max(0, Math.min(100, Math.round(Number(v)))));
    const save = async () => {
        setBusy(true);
        setNote(null);
        try {
            const r = await api<{ data: ApsReport }>('PUT', `${base}/aps/marks`, { marks: rows.filter((x) => x.subject).map((x) => ({ subject: x.subject, current: num(x.current), target: num(x.target) })) });
            load(r.data);
            setNote(t('aps.saved'));
        } catch (e) {
            setNote(e instanceof Error ? e.message : String(e));
        } finally {
            setBusy(false);
        }
    };

    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const check = (p: ApsProgramme): ApsCheck => (view === 'target' && p.target ? p.target : p.now);
    const groups: { key: ApsCheck['status']; title: string }[] = [{ key: 'meets', title: t('aps.meets') }, { key: 'close', title: t('aps.close') }, { key: 'not_yet', title: t('aps.notYet') }];
    const used = new Set(rows.map((r) => r.subject));

    return (
        <LearnLayout title={t('aps.title')} active="explore">
            <Link href="/learn/careers" className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('careers.all')}</Link>
            <h1 className="mt-3 font-display text-3xl font-extrabold">{t('aps.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('aps.intro')}</p>
            {report && (
                <div className="mt-5 space-y-6">
                    <section className="space-y-3 border p-4" style={box}>
                        <table className="w-full text-left">
                            <thead><tr className="text-sm" style={{ color: w.colors.textMuted }}><th className="py-1">{t('aps.subject')}</th><th>{t('aps.now')}</th><th>{t('aps.aim')}</th><th /></tr></thead>
                            <tbody>
                                {rows.map((r, i) => (
                                    <tr key={i} className="align-middle">
                                        <td className="py-1 pr-2">
                                            <select aria-label={t('aps.subject')} value={r.subject} onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, subject: e.target.value } : x)))}
                                                className="w-full rounded-xl border px-2 py-2" style={{ borderColor: w.colors.border }}>
                                                <option value="">—</option>
                                                {report.subjects.filter((s) => s.code === r.subject || !used.has(s.code)).map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}
                                            </select>
                                        </td>
                                        {(['current', 'target'] as const).map((k) => (
                                            <td key={k} className="pr-2">
                                                <div className="flex items-center gap-2">
                                                    <input inputMode="numeric" aria-label={k === 'current' ? t('aps.now') : t('aps.aim')} value={r[k]} maxLength={3}
                                                        onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, [k]: e.target.value.replace(/[^0-9]/g, '') } : x)))}
                                                        className="w-20 rounded-xl border px-2 py-2" style={{ borderColor: w.colors.border }} />
                                                    {r[k] !== '' && <span className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{t('aps.level', { n: nscLevel(Number(r[k])) })}</span>}
                                                </div>
                                            </td>
                                        ))}
                                        <td><button type="button" className="text-sm underline" onClick={() => setRows(rows.filter((_, j) => j !== i))}>{t('aps.remove')}</button></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <div className="flex flex-wrap items-center gap-3">
                            {rows.length < 10 && <button type="button" className="rounded-2xl border px-4 py-2 font-bold" style={{ borderColor: w.colors.border }} onClick={() => setRows([...rows, { subject: '', current: '', target: '' }])}>+ {t('aps.add')}</button>}
                            <button type="button" disabled={busy} onClick={() => void save()} className="rounded-2xl px-5 py-2 font-bold disabled:opacity-50" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('aps.save')}</button>
                            {note && <span role="status" className="text-sm font-bold">{note}</span>}
                        </div>
                        <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('aps.private')}</p>
                    </section>

                    {report.has_target && (
                        <div role="tablist" className="inline-flex rounded-full border p-1" style={{ borderColor: w.colors.border }}>
                            {(['now', 'target'] as const).map((v) => (
                                <button key={v} role="tab" aria-selected={view === v} type="button" onClick={() => setView(v)} className="rounded-full px-4 py-1 font-bold"
                                    style={{ background: view === v ? w.colors.primary : 'transparent', color: view === v ? w.colors.onPrimary : w.colors.text }}>{v === 'now' ? t('aps.viewNow') : t('aps.viewAim')}</button>
                            ))}
                        </div>
                    )}

                    {report.marks.some((m) => m.current !== null || m.target !== null) && (
                        <section className="space-y-3 border p-4" style={box}>
                            <h2 className="font-display text-xl font-extrabold">{t('aps.universities')}</h2>
                            <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                {report.universities.map((u) => {
                                    const aps = view === 'target' ? u.aps_target : u.aps;
                                    return (
                                        <li key={u.slug} className="rounded-2xl p-3" style={{ background: w.colors.backgroundAlt }}
                                            title={t('aps.ruleNote', { n: u.subjects, lo: t(`aps.lo.${u.life_orientation}`) }) + (u.notes ? ` ${u.notes}` : '')}>
                                            <div className="flex items-baseline justify-between gap-2">
                                                <span className="font-bold">{u.short_name ?? u.name}</span>
                                                <span className="font-display text-2xl font-extrabold">{aps ?? '—'}</span>
                                            </div>
                                            <p className="text-xs" style={{ color: w.colors.textMuted }}>
                                                {t('aps.ruleNote', { n: u.subjects, lo: t(`aps.lo.${u.life_orientation}`) })}{u.scale === 'percent' ? ` ${t('aps.scale.percent')}` : ''}
                                                {!u.rules_checked && <> · <b>{t('aps.unchecked')}</b></>}
                                            </p>
                                            {!u.complete && <p className="text-xs">{t('aps.incomplete', { n: u.subjects })}</p>}
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    )}

                    <section className="space-y-3">
                        <h2 className="font-display text-xl font-extrabold">{t('aps.within')}</h2>
                        {report.programmes.length === 0 && <p style={{ color: w.colors.textMuted }}>{t('aps.none')}</p>}
                        {groups.map((g) => {
                            const list = report.programmes.filter((p) => check(p).status === g.key);
                            if (list.length === 0) return null;
                            return (
                                <div key={g.key} className="space-y-2">
                                    <h3 className="font-bold">{g.title} ({list.length})</h3>
                                    <ul className="space-y-2">
                                        {list.map((p) => {
                                            const c = check(p);
                                            return (
                                                <li key={p.id} className="border p-3" style={box}>
                                                    <p className="font-bold">{p.institution.short_name ?? p.institution.name} · {p.name}</p>
                                                    <p className="text-sm">
                                                        {c.aps_needed !== null && t('aps.needs', { n: c.aps_needed })} · APS {c.aps}{c.aps_short > 0 ? ` · ${t('aps.short', { n: c.aps_short })}` : ''}
                                                    </p>
                                                    {c.missing.map((m, i) => (
                                                        <p key={i} className="text-sm" style={{ color: w.colors.accentText }}>
                                                            {m.have !== null
                                                                ? t('aps.missingLevel', { subjects: m.subjects.join(t('careers.study.or')), need: m.need, have: m.have })
                                                                : t('aps.missingSubject', { subjects: m.subjects.join(t('careers.study.or')), need: m.need })}
                                                        </p>
                                                    ))}
                                                    {c.missing.length === 0 && p.requirements.length > 0 && <p className="text-xs" style={{ color: w.colors.textMuted }}>{p.requirements.map((gr) => requirementText(gr, (n) => t('careers.study.level', { n }), t('careers.study.or'))).join('; ')}</p>}
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </div>
                            );
                        })}
                        <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('aps.disclaimer')}</p>
                    </section>
                </div>
            )}
        </LearnLayout>
    );
}
