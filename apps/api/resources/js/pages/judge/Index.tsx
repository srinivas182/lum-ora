import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Alert, Button, Card, Logo } from '../../components/ui';
import { DesignView } from '../../components/workbench/DesignPlayer';
import type { DesignDoc } from '@lumora/core';

interface Rubric { key: string; label: string; weight: number }
interface Entry { uuid: string; code: string; work: Record<string, unknown> | null; scores: Record<string, number> | null; comment: string | null; conflict: boolean; done: boolean }
interface Comp { uuid: string; title: string; brief: string; engine: 'design' | 'code'; scene: { artboard?: { w: number; h: number } } | null; closes_at: string; judging_closes_at: string; state: 'entries_open' | 'judging' | 'closed' | 'published'; rubric: Rubric[]; entries: Entry[] }

const day = (iso: string) => new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Africa/Johannesburg' });

/**
 * The judging portal (Sprint 19C), website only. Entries show an anonymous code
 * and the work itself; each criterion is scored 1–5 with an optional comment.
 * A judge who recognises an entry declares it, and another judge takes it.
 */
export default function JudgeIndex({ name, competitions }: { name: string; competitions: Comp[] }) {
    const { errors, flash } = usePage<{ errors: Record<string, string>; flash?: { status?: string } }>().props;
    return (
        <>
            <Head title="Judge · Lumora" />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="sticky top-0 z-10 border-b border-lumora-line bg-white/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-5">
                        <span className="flex items-center gap-3"><Logo size={30} /><span className="font-display font-extrabold">Lumora judging</span></span>
                        <div className="flex items-center gap-3">
                            <span className="hidden text-sm font-bold md:inline">{name}</span>
                            <button type="button" onClick={() => router.post('/sign-out')} className="rounded-full px-3 py-2 text-sm font-bold text-lumora-muted ring-1 ring-lumora-line">Sign out</button>
                        </div>
                    </div>
                </header>
                <main className="mx-auto max-w-5xl space-y-6 px-5 py-8">
                    <div>
                        <h1 className="font-display text-3xl font-extrabold">Thank you for judging</h1>
                        <p className="mt-1 max-w-3xl text-lumora-muted">Entries show a code, never a name, age or school. Score each criterion from 1 (not yet) to 5 (outstanding). If you think you know who made an entry, tell us and another judge will score it.</p>
                    </div>
                    {flash?.status && <Alert tone="success">{flash.status}</Alert>}
                    {Object.values(errors ?? {}).length > 0 && <Alert tone="error">{Object.values(errors).join(' ')}</Alert>}
                    {competitions.length === 0 && <Card><p>You have no competitions to judge yet.</p></Card>}
                    {competitions.map((c) => (
                        <section key={c.uuid} className="space-y-4">
                            <Card>
                                <h2 className="font-display text-2xl font-extrabold">{c.title}</h2>
                                <p className="mt-1">{c.brief}</p>
                                <p className="mt-2 text-sm font-bold">
                                    {c.state === 'entries_open' && `Entries close on ${day(c.closes_at)}. Judging opens then.`}
                                    {c.state === 'judging' && `Please finish by ${day(c.judging_closes_at)}. ${c.entries.filter((e) => e.done).length} of ${c.entries.length} done.`}
                                    {c.state === 'closed' && 'Judging has closed. Lumora is checking the scores.'}
                                    {c.state === 'published' && 'Results are published. Thank you!'}
                                </p>
                            </Card>
                            {c.entries.map((e) => <EntryCard key={e.uuid} c={c} e={e} />)}
                        </section>
                    ))}
                </main>
            </div>
        </>
    );
}

function EntryCard({ c, e }: { c: Comp; e: Entry }) {
    const [scores, setScores] = useState<Record<string, number>>(e.scores ?? {});
    const [comment, setComment] = useState(e.comment ?? '');
    const [busy, setBusy] = useState(false);
    const send = (body: Record<string, unknown>) => { setBusy(true); router.put(`/judge/entries/${e.uuid}`, body as never, { preserveScroll: true, onFinish: () => setBusy(false) }); };
    const complete = c.rubric.every((r) => (scores[r.key] ?? 0) >= 1);
    const total = c.rubric.reduce((n, r) => n + (scores[r.key] ?? 0) * r.weight, 0);
    const max = c.rubric.reduce((n, r) => n + 5 * r.weight, 0);
    return (
        <Card>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-display text-xl font-extrabold">Entry {e.code}</h3>
                {e.conflict ? <span className="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold">Passed to another judge</span> : e.done && <span className="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">Scored · {Math.round((total / max) * 100)}/100</span>}
            </div>
            {!e.conflict && (
                <div className="mt-3 grid gap-5 md:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="overflow-hidden rounded-2xl border border-lumora-line bg-white">
                        {c.engine === 'design' && e.work && c.scene?.artboard
                            ? <div className="mx-auto max-w-md p-3"><DesignView artboard={c.scene.artboard} doc={e.work as unknown as DesignDoc} label={`Entry ${e.code}`} /></div>
                            : <pre className="max-h-[28rem] overflow-auto p-4 text-sm">{String(e.work?.code ?? '')}</pre>}
                    </div>
                    <div className="space-y-3">
                        {c.rubric.map((r) => (
                            <fieldset key={r.key}>
                                <legend className="text-sm font-bold">{r.label}{r.weight > 1 ? ` (counts ×${r.weight})` : ''}</legend>
                                <div className="mt-1 flex gap-1">
                                    {[1, 2, 3, 4, 5].map((n) => (
                                        <button key={n} type="button" aria-pressed={scores[r.key] === n} aria-label={`${r.label}: ${n}`} onClick={() => setScores({ ...scores, [r.key]: n })}
                                            className={`h-10 w-10 rounded-xl text-sm font-bold ring-1 ${scores[r.key] === n ? 'bg-lumora-yellow ring-lumora-charcoal' : 'bg-white ring-lumora-line'}`}>{n}</button>
                                    ))}
                                </div>
                            </fieldset>
                        ))}
                        <label className="block text-sm font-bold">Comment for Lumora (optional)
                            <textarea value={comment} maxLength={600} onChange={(ev) => setComment(ev.target.value)} rows={3} className="mt-1 block w-full rounded-xl border border-lumora-line p-2 font-normal" />
                        </label>
                        <div className="flex flex-wrap items-center gap-3">
                            <Button disabled={!complete || busy} onClick={() => send({ scores, comment: comment || null })}>{e.done ? 'Update score' : 'Save score'}</Button>
                            <button type="button" disabled={busy} className="text-sm underline" onClick={() => send({ conflict: true })}>I know who made this</button>
                        </div>
                    </div>
                </div>
            )}
        </Card>
    );
}
