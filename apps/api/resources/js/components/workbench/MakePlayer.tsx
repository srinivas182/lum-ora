import { router } from '@inertiajs/react';
import { makeStepDone, wordCount, type MakeDesign } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { api, type ChallengeTestReply, type ChallengeView, type MakeEvidence, type WorkbenchResult } from '../../lib/api';
import { celebrate } from '../Celebration';
import { useLocale, useT } from '../../lib/i18n';

type Brief = { make?: Record<string, string>; materials?: Record<string, string>[]; safety?: Record<string, string>; evidence?: { kinds?: string[] } };

/**
 * Make & show player (Sprint 10B, spec §4.2), the same as the app: the brief
 * and materials, photo, short video (≤ 30 s) and voice note (≤ 60 s) uploads
 * that are checked automatically, a reflection, and "Share my make".
 */
export function MakePlayer({ c, learnerUuid, world }: { c: ChallengeView; learnerUuid: string; world: WorldKey }) {
    const t = useT();
    const locale = useLocale();
    const w = worlds[world];
    const brief = c.scene as unknown as Brief;
    const kinds = brief.evidence?.kinds ?? ['photo'];
    const [design, setDesign] = useState<MakeDesign>(() => (c.attempt?.design ?? c.start) as MakeDesign);
    const [evidence, setEvidence] = useState<MakeEvidence[]>(c.evidence ?? []);
    const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
    const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
    const [reply, setReply] = useState<ChallengeTestReply | null>(null);
    const [busy, setBusy] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [hints, setHints] = useState<Set<number>>(new Set());
    const [recording, setRecording] = useState<MediaRecorder | null>(null);
    const starting = useRef<Promise<string | null> | null>(null);
    const timer = useRef<number | null>(null);
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const pick = (v?: Record<string, string>) => (v ? v[locale] ?? v.en ?? '' : '');

    const ensure = async (): Promise<string | null> => {
        if (attempt || !c.can_build) return attempt;
        starting.current ??= api<{ data: { uuid: string } }>('POST', `/api/v1/learners/${learnerUuid}/challenges/${c.uuid}/attempts`).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
        return starting.current;
    };

    // Poll while anything is being checked.
    useEffect(() => {
        if (!attempt || !evidence.some((e) => e.status === 'checking')) return;
        const id = window.setInterval(() => {
            void api<{ data: MakeEvidence[] }>('GET', `/api/v1/learners/${learnerUuid}/challenge-attempts/${attempt}/evidence?lang=${locale}`).then((r) => setEvidence(r.data)).catch(() => undefined);
        }, 2500);
        return () => window.clearInterval(id);
    }, [attempt, evidence, learnerUuid, locale]);

    const upload = async (kind: 'photo' | 'video' | 'voice', file: Blob, name: string) => {
        setError(null);
        setUploading(true);
        try {
            const id = await ensure();
            if (!id) return;
            const form = new FormData();
            form.append('kind', kind);
            form.append('file', file, name);
            const r = await api<{ data: MakeEvidence }>('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}/evidence`, form);
            setEvidence((list) => [...list, r.data]);
            setResult(null);
        } catch (e) {
            setError((e as { message?: string }).message ?? t('workbench.make.failed'));
        } finally {
            setUploading(false);
        }
    };

    const onVideo = (file: File) => {
        const v = document.createElement('video');
        v.preload = 'metadata';
        v.onloadedmetadata = () => {
            URL.revokeObjectURL(v.src);
            if (v.duration > 31) setError(t('workbench.make.tooLong'));
            else void upload('video', file, file.name);
        };
        v.onerror = () => void upload('video', file, file.name);
        v.src = URL.createObjectURL(file);
    };

    const record = async () => {
        if (recording) { recording.stop(); return; }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const rec = new MediaRecorder(stream);
            const chunks: Blob[] = [];
            rec.ondataavailable = (e) => chunks.push(e.data);
            rec.onstop = () => {
                stream.getTracks().forEach((tr) => tr.stop());
                setRecording(null);
                void upload('voice', new Blob(chunks, { type: rec.mimeType || 'audio/webm' }), 'voice.webm');
            };
            rec.start();
            setRecording(rec);
            window.setTimeout(() => { if (rec.state === 'recording') rec.stop(); }, 60_000);
        } catch {
            setError(t('workbench.make.failed'));
        }
    };

    const remove = (e: MakeEvidence) => void api('DELETE', `/api/v1/learners/${learnerUuid}/evidence/${e.uuid}`).then(() => setEvidence((list) => list.filter((x) => x.uuid !== e.uuid))).catch(() => undefined);
    const setReflection = (text: string) => {
        const next = { ...design, reflection: text };
        setDesign(next);
        if (timer.current) window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => { void ensure().then((id) => (id ? api('PUT', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}`, { design: next }) : null)).catch(() => undefined); }, 800);
    };
    const submit = async () => {
        setBusy(true);
        try {
            const id = await ensure();
            if (!id) return;
            const next = { evidence: evidence.filter((e) => e.status === 'passed').map((e) => e.uuid), reflection: design.reflection };
            const r = await api<{ data: ChallengeTestReply }>('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}/test`, { design: next });
            celebrate(r.data.celebrate);
            setResult(r.data.result);
            setReply(r.data);
        } finally {
            setBusy(false);
        }
    };

    const tone = (s: string) => (s === 'passed' ? '#2E9E5B' : s === 'failed' ? '#C2410C' : w.colors.textMuted);
    const statusText = (s: string) => (s === 'passed' ? `✓ ${t('workbench.make.passed')}` : s === 'failed' ? t('workbench.make.failed') : t('workbench.make.checking'));
    const pillStyle = { borderColor: w.colors.border, borderRadius: w.radius.md, minHeight: w.touchTarget };

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div className="space-y-3">
                <section className="space-y-3 border p-4" style={box}>
                    {pick(brief.make) !== c.brief && <p className="text-lg font-semibold">{pick(brief.make)}</p>}
                    {brief.materials && brief.materials.length > 0 && (
                        <div><h2 className="font-bold">{t('workbench.make.materials')}</h2><ul className="list-disc pl-5">{brief.materials.map((m, i) => <li key={i}>{pick(m)}</li>)}</ul></div>
                    )}
                    {brief.safety && pick(brief.safety) && <p className="rounded-xl p-3 text-sm font-semibold" style={{ background: w.colors.accentSoft }}>🦺 {t('workbench.make.safety')}: {pick(brief.safety)}</p>}
                </section>
                <section className="space-y-3 border p-4" style={box} aria-label={t('workbench.make.show')}>
                    <h2 className="font-display text-xl font-extrabold">{t('workbench.make.show')}</h2>
                    <p className="text-sm" style={{ color: w.colors.textMuted }}>🔒 {t('workbench.make.private')}</p>
                    {c.can_build && (
                        <div className="flex flex-wrap gap-2">
                            {kinds.includes('photo') && <label className="cursor-pointer border px-4 py-3 font-bold" style={pillStyle}>📷 {t('workbench.make.add.photo')}<input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" className="sr-only" disabled={uploading} onChange={(e) => { const f = e.target.files?.[0]; if (f) void upload('photo', f, f.name); e.target.value = ''; }} /></label>}
                            {kinds.includes('video') && <label className="cursor-pointer border px-4 py-3 font-bold" style={pillStyle}>🎬 {t('workbench.make.add.video')}<input type="file" accept="video/mp4,video/quicktime,video/webm" capture="environment" className="sr-only" disabled={uploading} onChange={(e) => { const f = e.target.files?.[0]; if (f) onVideo(f); e.target.value = ''; }} /></label>}
                            {kinds.includes('voice') && typeof MediaRecorder !== 'undefined' && <button type="button" onClick={() => void record()} className="border px-4 py-3 font-bold" style={{ ...pillStyle, background: recording ? w.colors.accentSoft : 'transparent' }}>🎙️ {recording ? t('workbench.make.recording') : t('workbench.make.add.voice')}</button>}
                        </div>
                    )}
                    {uploading && <p className="text-sm font-bold">{t('workbench.make.uploading')}</p>}
                    {error && <p className="text-sm font-bold text-red-700" role="alert">{error}</p>}
                    <ul className="grid gap-3 sm:grid-cols-2">
                        {evidence.map((e) => (
                            <li key={e.uuid} className="space-y-2 border p-2" style={{ borderColor: w.colors.border, borderRadius: w.radius.md }}>
                                {e.kind === 'photo' && <img src={e.url} alt={t('workbench.make.add.photo')} className="aspect-[4/3] w-full rounded-lg object-cover" />}
                                {e.kind === 'video' && <video src={e.url} poster={e.poster ?? undefined} controls preload="none" className="aspect-video w-full rounded-lg bg-black" />}
                                {e.kind === 'voice' && <div><p className="text-sm font-bold">🎙️ {t('workbench.make.voice')}</p><audio src={e.url} controls className="w-full" /></div>}
                                <div className="flex items-center justify-between gap-2 text-sm">
                                    <span className="font-bold" style={{ color: tone(e.status) }} aria-live="polite">{statusText(e.status)}</span>
                                    {c.can_build && <button type="button" className="underline" onClick={() => remove(e)}>{t('workbench.remove')}</button>}
                                </div>
                                {e.reason && <p className="text-sm">{e.reason}</p>}
                            </li>
                        ))}
                    </ul>
                </section>
                <section className="space-y-2 border p-4" style={box}>
                    <label htmlFor="reflection" className="font-display text-lg font-extrabold">{t('workbench.make.reflection.label')}</label>
                    <textarea id="reflection" rows={4} maxLength={600} disabled={!c.can_build} value={design.reflection} onChange={(e) => setReflection(e.target.value)} className="w-full border p-3" style={{ borderColor: w.colors.border, borderRadius: w.radius.md }} />
                    <p className="text-right text-xs" style={{ color: w.colors.textMuted }}>{wordCount(design.reflection)}</p>
                </section>
            </div>
            <aside className="space-y-3">
                <section className="space-y-2 border p-4" style={box}>
                    <h2 className="font-display text-xl font-extrabold">{t('workbench.steps')}</h2>
                    <ol className="space-y-3">{c.steps.map((s, i) => {
                        const done = makeStepDone(design, evidence, s.check as { key: string; min?: number; min_words?: number } | null);
                        return (
                            <li key={i} className="space-y-1">
                                <p className="flex gap-2 font-semibold"><span aria-hidden>{done ? '✅' : `${i + 1}.`}</span><span>{s.text}</span></p>
                                {s.hint && (hints.has(i) ? <p className="rounded-xl p-2 text-sm" style={{ background: w.colors.accentSoft }}>💡 {s.hint}</p>
                                    : <button type="button" className="text-sm font-bold underline" style={{ color: w.colors.accentText }} onClick={() => { setHints(new Set(hints).add(i)); if (attempt) void api('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${attempt}/hint`).catch(() => undefined); }}>{t('workbench.hint')}</button>)}
                            </li>
                        );
                    })}</ol>
                </section>
                {c.can_build && <button type="button" disabled={busy || !evidence.some((e) => e.status === 'passed')} onClick={() => void submit()} className="w-full px-4 py-3 font-display text-lg font-extrabold disabled:opacity-50"
                    style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md, minHeight: w.touchTarget + 8 }}>🎨 {t('workbench.make.submit')}</button>}
                {result && !busy && (
                    <section className="space-y-2 border p-4" style={{ ...box, borderColor: result.passed ? '#2E9E5B' : w.colors.border }} aria-live="polite">
                        <p className="font-display text-xl font-extrabold">{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</p>
                        <ul className="space-y-1 text-sm">{result.checks.map((ch, i) => <li key={i}>{ch.passed ? '✅' : '⚠️'} {t(ch.message as 'workbench.make.evidence', ch.params)}</li>)}</ul>
                        {result.passed && (reply?.next ?? c.next) && <button type="button" onClick={() => router.visit(`/learn/build/${reply?.next ?? c.next}`)} className="w-full px-4 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md }}>{t('workbench.next')} →</button>}
                    </section>
                )}
            </aside>
        </div>
    );
}
