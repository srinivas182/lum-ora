import { isClassCode, normaliseClassCode } from '@lumora/core';
import { useEffect, useState } from 'react';
import { api, messageOf, type SchoolLinkView, type SchoolLookup } from '../lib/api';
import { useLocale, useT } from '../lib/i18n';
import { Alert, Button, Field, TextInput } from './ui';

/**
 * Link a learner to a school class (Sprint 10D, S10-6), the same as the app:
 * the parent (or a teen on their own login) enters the class code, sees the
 * school and class, agrees to share progress, and joins. Leaving keeps all
 * of the learner's own learning.
 */
export function SchoolLinkCard({ learnerUuid, name }: { learnerUuid: string; name: string }) {
    const t = useT();
    const locale = useLocale();
    const [view, setView] = useState<SchoolLinkView | null>(null);
    const [step, setStep] = useState<'idle' | 'code' | 'confirm' | 'leave'>('idle');
    const [code, setCode] = useState('');
    const [found, setFound] = useState<SchoolLookup | null>(null);
    const [agree, setAgree] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const base = `/api/v1/learners/${learnerUuid}/school`;

    useEffect(() => { void api<{ data: SchoolLinkView }>('GET', base).then((r) => setView(r.data)).catch(() => undefined); }, [base]);
    if (!view) return null;

    const reset = () => { setStep('idle'); setCode(''); setFound(null); setAgree(false); setError(undefined); };
    const run = async (fn: () => Promise<void>) => {
        setBusy(true); setError(undefined);
        try { await fn(); } catch (e) { setError(messageOf(e, 'code')); } finally { setBusy(false); }
    };
    const find = () => run(async () => { const r = await api<{ data: SchoolLookup }>('POST', `${base}/lookup`, { code }); setFound(r.data); setStep('confirm'); });
    const join = () => run(async () => { const r = await api<{ data: Pick<SchoolLinkView, 'school'> }>('POST', base, { code, consent: true }); setView({ ...view, school: r.data.school }); reset(); });
    const leave = () => run(async () => { await api('DELETE', base); setView({ ...view, school: null }); reset(); });
    const s = view.school;

    return (
        <section className="space-y-3 rounded-3xl border border-lumora-line bg-white p-5" aria-label={t('school.title')}>
            <h3 className="font-display text-lg font-extrabold">🏫 {t('school.title')}</h3>
            {s ? (
                <>
                    <p className="font-bold">{t('school.linked', { name, class: s.class, school: s.school })}</p>
                    <p className="text-sm text-lumora-muted">{t('school.since', { date: new Date(s.joined_at).toLocaleDateString(locale === 'zu' ? 'zu-ZA' : 'en-ZA', { day: 'numeric', month: 'long', year: 'numeric' }) })} · {t('school.sees')}</p>
                </>
            ) : (
                <p className="text-sm text-lumora-muted">{t('school.none', { name })}</p>
            )}
            {error && <Alert tone="error">{error}</Alert>}

            {!view.can_change ? (
                <p className="text-xs text-lumora-muted">{t('school.parentOnly')}</p>
            ) : step === 'idle' ? (
                <div className="flex flex-wrap gap-2">
                    <Button variant={s ? 'ghost' : 'primary'} onClick={() => setStep('code')}>{t('school.link')}</Button>
                    {s && <Button variant="ghost" onClick={() => setStep('leave')}>{t('school.leave')}</Button>}
                </div>
            ) : step === 'code' ? (
                <form className="flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); void find(); }}>
                    <Field label={t('school.code')} htmlFor={`code-${learnerUuid}`}>
                        <TextInput id={`code-${learnerUuid}`} autoFocus autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={8}
                            className="font-mono text-xl tracking-[0.3em]" value={code} onChange={(e) => setCode(normaliseClassCode(e.target.value))} />
                    </Field>
                    <Button type="submit" disabled={!isClassCode(code)} loading={busy}>{t('school.find')}</Button>
                    <Button type="button" variant="ghost" onClick={reset}>{t('school.cancel')}</Button>
                </form>
            ) : step === 'confirm' && found ? (
                <div className="space-y-3 rounded-2xl bg-lumora-canvas p-4">
                    <p className="text-sm font-bold text-lumora-muted">{t('school.confirm')}</p>
                    <p className="font-display text-xl font-extrabold">{t('school.confirm.class', { class: found.class, school: found.school })}</p>
                    {found.grade && <p className="text-sm">{t('school.confirm.grade', { grade: found.grade })}{found.learner_grade && found.learner_grade !== found.grade ? ` · ${name}: ${found.learner_grade}` : ''}</p>}
                    <p className="text-sm text-lumora-muted">{view.consent.explanation}</p>
                    <label className="flex items-start gap-3 text-sm font-bold">
                        <input type="checkbox" className="mt-1 h-5 w-5" checked={agree} onChange={(e) => setAgree(e.target.checked)} />
                        <span>{t('school.agree', { name })}</span>
                    </label>
                    <div className="flex gap-2">
                        <Button disabled={!agree} loading={busy} onClick={() => void join()}>{t('school.join')}</Button>
                        <Button variant="ghost" onClick={reset}>{t('school.cancel')}</Button>
                    </div>
                </div>
            ) : step === 'leave' && s ? (
                <div className="space-y-3 rounded-2xl bg-lumora-canvas p-4">
                    <p className="text-sm">{t('school.leave.confirm', { name, school: s.school })}</p>
                    <div className="flex gap-2">
                        <Button variant="danger" loading={busy} onClick={() => void leave()}>{t('school.leave')}</Button>
                        <Button variant="ghost" onClick={reset}>{t('school.cancel')}</Button>
                    </div>
                </div>
            ) : null}
        </section>
    );
}
