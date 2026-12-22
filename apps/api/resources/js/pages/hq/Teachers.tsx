import { router } from '@inertiajs/react';
import React, { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, TextInput } from '../../components/ui';

interface Doc { kind: string; label: string; uploaded: boolean; id?: number; name?: string; size?: number; status: string | null; note?: string | null }
interface Teacher {
    id: number; status: string; display_name: string | null; bio: string | null; subject_names: string[]; grade_names: string[]; languages: string[]; province: string | null;
    hourly_rate: number | null; sace_number: string | null; demo_url: string | null; demo_notes: string | null; submitted_at: string | null; decision_note: string | null;
    kind: 'teacher' | 'mentor'; job_title: string | null; organisation: string | null; areas: string[]; career_names: string[]; volunteer: boolean;
    documents: Doc[]; missing: string[]; demo_scores: Record<string, number> | null; demo_review_note: string | null; user: { name: string; email: string | null; phone: string | null; joined: string | null };
}
interface Props {
    show: string; kind: 'teacher' | 'mentor'; kindCounts: Record<string, number>; counts: Record<string, number>; teachers: { id: number; name: string; status: string; submitted_at: string | null; province: string | null }[];
    current: Teacher | null; criteria: Record<string, string>; canDecide: boolean;
}

const TABS: [string, string][] = [['submitted', 'To review'], ['changes_requested', 'Changes asked'], ['approved', 'Approved'], ['draft', 'Not sent yet'], ['rejected', 'Rejected'], ['suspended', 'Suspended'], ['all', 'All']];
const LABEL: Record<string, string> = { draft: 'Not sent yet', submitted: 'To review', changes_requested: 'Changes asked', approved: 'Approved', rejected: 'Rejected', suspended: 'Suspended' };

/**
 * HQ → Teachers (Sprint 16B): applications by status; open each document
 * (every view is logged), accept or reject it, score the demo lesson on four
 * parts, then approve, ask for changes, reject or suspend.
 */
export default function Teachers({ show, kind, kindCounts, counts, teachers, current, criteria }: Props) {
    const mentor = kind === 'mentor';
    return (
        <HqLayout title={mentor ? 'Mentors' : 'Teachers'}>
            <div className="max-w-6xl space-y-5">
                {/* Sprint 20A: mentors are vetted on the same page. */}
                <div className="flex gap-2" role="tablist" aria-label="Teachers or mentors">
                    {(['teacher', 'mentor'] as const).map((k) => (
                        <button key={k} type="button" role="tab" aria-selected={kind === k} onClick={() => router.get('/hq/teachers', { kind: k, show })}
                            className={`rounded-xl px-4 py-2 font-display font-extrabold ${kind === k ? 'bg-lumora-yellow' : 'bg-white ring-1 ring-lumora-line'}`}>{k === 'mentor' ? 'Mentors' : 'Teachers'}{kindCounts[k] ? ` · ${kindCounts[k]} to review` : ''}</button>
                    ))}
                </div>
                {mentor ? (
                    <p className="text-lumora-muted">Check the ID matches the name, the police clearance is less than 6 months old and the proof of work or study fits what they say they do. Hold a 20-minute intro call and score it; approve only when every document is accepted and each part scores at least 3. Opening a document is logged.</p>
                ) : (
                <p className="text-lumora-muted">
                    Check every document against the teacher's details: ID matches the name, the qualification is real, the SACE number is on the certificate and the SACE register, and the police
                    clearance is less than 6 months old. Approve only when every document is accepted and each part of the demo lesson scores at least 3. Opening a document is logged.
                </p>
                )}
                <div className="flex flex-wrap gap-2">
                    {TABS.map(([k, l]) => (
                        <button key={k} type="button" onClick={() => router.get('/hq/teachers', { kind, show: k })}
                            className={`rounded-full px-4 py-1 text-sm font-bold ${show === k ? 'bg-lumora-charcoal text-white' : 'bg-slate-100'}`}>{l}{k !== 'all' && counts[k] ? ` (${counts[k]})` : ''}</button>
                    ))}
                </div>
                <div className="grid gap-6 lg:grid-cols-[16rem_1fr]">
                    <nav aria-label="Applications" className="space-y-1">
                        {teachers.length === 0 && <p className="text-sm text-lumora-muted">None here.</p>}
                        {teachers.map((t) => (
                            <button key={t.id} type="button" onClick={() => router.get('/hq/teachers', { kind, show, t: t.id }, { preserveScroll: true })}
                                className={`block w-full rounded-xl px-3 py-2 text-left text-sm ${current?.id === t.id ? 'bg-lumora-charcoal text-white' : 'hover:bg-slate-100'}`}>
                                <span className="font-semibold">{t.name}</span><br /><span className="text-xs opacity-80">{LABEL[t.status]}{t.submitted_at ? ` · sent ${t.submitted_at}` : ''}</span>
                            </button>
                        ))}
                    </nav>
                    {current ? <Detail key={current.id} t={current} criteria={criteria} /> : <Card><p className="text-lumora-muted">Choose an application.</p></Card>}
                </div>
            </div>
        </HqLayout>
    );
}

function Detail({ t, criteria }: { t: Teacher; criteria: Record<string, string> }) {
    const [scores, setScores] = useState<Record<string, number>>(t.demo_scores ?? {});
    const [demoNote, setDemoNote] = useState(t.demo_review_note ?? '');
    const [note, setNote] = useState('');
    const [reject, setReject] = useState<Record<number, string>>({});
    const decide = (decision: string) => router.put(`/hq/teachers/${t.id}/decision`, { decision, note: note || null }, { preserveScroll: true });
    return (
        <div className="space-y-5">
            <Card>
                <h2 className="font-display text-xl font-extrabold">{t.display_name}</h2>
                <p className="text-sm text-lumora-muted">{LABEL[t.status]} · account {t.user.name} · {t.user.phone ?? ''} {t.user.email ?? ''} · joined {t.user.joined}</p>
                {t.kind === 'mentor' ? (
                <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                    <div><dt className="font-bold">Works as</dt><dd>{t.job_title ?? '—'}{t.organisation ? ` · ${t.organisation}` : ''}</dd></div>
                    <div><dt className="font-bold">Strength areas</dt><dd>{t.areas.join(', ') || '—'}</dd></div>
                    <div><dt className="font-bold">Careers</dt><dd>{t.career_names.join(', ') || '—'}</dd></div>
                    <div><dt className="font-bold">Languages</dt><dd>{t.languages.join(', ') || '—'}</dd></div>
                    <div><dt className="font-bold">Province · rate</dt><dd>{t.province ?? '—'} · {t.volunteer ? 'Volunteer (free)' : t.hourly_rate ? `R${t.hourly_rate}/hour` : '—'}</dd></div>
                </dl>
                ) : (
                <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                    <div><dt className="font-bold">Subjects</dt><dd>{t.subject_names.join(', ') || '—'}</dd></div>
                    <div><dt className="font-bold">Grades</dt><dd>{t.grade_names.join(', ') || '—'}</dd></div>
                    <div><dt className="font-bold">Languages</dt><dd>{t.languages.join(', ') || '—'}</dd></div>
                    <div><dt className="font-bold">Province · rate</dt><dd>{t.province ?? '—'} · {t.hourly_rate ? `R${t.hourly_rate}/hour` : '—'}</dd></div>
                    <div><dt className="font-bold">SACE number</dt><dd>{t.sace_number ?? '—'}</dd></div>
                </dl>
                )}
                {t.bio && <p className="mt-3 text-sm">{t.bio}</p>}
                {t.missing.length > 0 && <div className="mt-3"><Alert tone="warning">Missing: {t.missing.join(', ')}.</Alert></div>}
            </Card>

            <Card>
                <h3 className="font-display text-lg font-extrabold">Documents</h3>
                <ul className="mt-3 space-y-3">
                    {t.documents.map((d) => (
                        <li key={d.kind} className="rounded-2xl bg-slate-50 p-3">
                            <div className="flex flex-wrap items-center gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="font-bold">{d.label}</p>
                                    <p className="text-sm text-lumora-muted">{d.uploaded ? `${d.name} · ${Math.round((d.size ?? 0) / 1024)} KB · ${d.status}` : 'Not uploaded'}{d.note ? ` · ${d.note}` : ''}</p>
                                </div>
                                {d.uploaded && d.id && (
                                    <>
                                        <a href={`/hq/teachers/documents/${d.id}`} target="_blank" rel="noreferrer" className="rounded-full px-3 py-1 text-sm font-bold ring-1 ring-slate-300">Open</a>
                                        <Button onClick={() => router.put(`/hq/teachers/documents/${d.id}`, { status: 'accepted' }, { preserveScroll: true })}>Accept</Button>
                                        <TextInput aria-label={`Why ${d.label} is rejected`} placeholder="Reason (shown to the teacher)" value={reject[d.id] ?? ''} onChange={(e) => setReject({ ...reject, [d.id as number]: e.target.value })} />
                                        <Button variant="ghost" onClick={() => router.put(`/hq/teachers/documents/${d.id}`, { status: 'rejected', note: reject[d.id as number] ?? '' }, { preserveScroll: true })}>Reject</Button>
                                    </>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </Card>

            <Card>
                <h3 className="font-display text-lg font-extrabold">{t.kind === 'mentor' ? 'Intro call' : 'Demo lesson'}</h3>
                {t.kind === 'mentor' ? <p className="text-sm text-lumora-muted">Score the 20-minute video call you held with the mentor.</p> : t.demo_url ? <a href={t.demo_url} target="_blank" rel="noreferrer noopener" className="font-bold underline">{t.demo_url}</a> : <p className="text-sm">No link yet.</p>}
                {t.kind !== 'mentor' && t.demo_notes && <p className="text-sm text-lumora-muted">{t.demo_notes}</p>}
                <div className="mt-3 grid gap-3 sm:grid-cols-2">
                    {Object.entries(criteria).map(([k, label]) => (
                        <fieldset key={k}>
                            <legend className="text-sm font-bold">{label}</legend>
                            <div className="mt-1 flex gap-1">
                                {[1, 2, 3, 4, 5].map((n) => (
                                    <button key={n} type="button" aria-pressed={scores[k] === n} onClick={() => setScores({ ...scores, [k]: n })}
                                        className={`h-9 w-9 rounded-full text-sm font-bold ring-1 ${scores[k] === n ? 'bg-lumora-charcoal text-white' : 'bg-white ring-slate-300'}`}>{n}</button>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                </div>
                <div className="mt-3"><Field label="Review note (HQ only)" htmlFor="dn"><TextInput id="dn" value={demoNote} maxLength={1000} onChange={(e) => setDemoNote(e.target.value)} /></Field></div>
                <div className="mt-3"><Button onClick={() => router.put(`/hq/teachers/${t.id}/demo`, { scores, note: demoNote || null }, { preserveScroll: true })}>Save scores</Button></div>
            </Card>

            <Card>
                <h3 className="font-display text-lg font-extrabold">Decision</h3>
                {t.decision_note && <p className="text-sm text-lumora-muted">Last note: {t.decision_note}</p>}
                <Field label={`Note to the ${t.kind} (needed for changes or rejection)`} htmlFor="note"><TextInput id="note" value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} /></Field>
                <div className="mt-3 flex flex-wrap gap-2">
                    <Button onClick={() => decide('approve')}>Approve</Button>
                    <Button variant="ghost" onClick={() => decide('changes')}>Ask for changes</Button>
                    <Button variant="ghost" onClick={() => decide('reject')}>Reject</Button>
                    {t.status === 'approved' && <Button variant="ghost" onClick={() => decide('suspend')}>Suspend</Button>}
                </div>
            </Card>
        </div>
    );
}
