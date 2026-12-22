import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Alert, Button, Card, Field, Logo, Select, Steps, TextInput } from '../../components/ui';
import { lessonTime, rands } from '@lumora/core';
import { api, messageOf, type LessonLists, type LessonView, type TeacherDuty, type TeacherRating, type TeacherReview } from '../../lib/api';

interface Doc { kind: string; label: string; uploaded: boolean; id?: number; name?: string; size?: number; status: string | null; note?: string | null }
interface Profile {
    id: number; status: string; display_name: string | null; bio: string | null; subjects: string[]; grades: string[]; languages: string[];
    province: string | null; hourly_rate: number | null; sace_number: string | null; demo_url: string | null; demo_notes: string | null;
    submitted_at: string | null; decided_at: string | null; decision_note: string | null; documents: Doc[]; missing: string[];
    // Sprint 20A: mentors.
    kind: 'teacher' | 'mentor'; job_title: string | null; organisation: string | null; areas: string[]; careers: string[]; career_names: string[]; volunteer: boolean;
}
interface Options { subjects: { code: string; name: string }[]; grades: { code: string; name: string }[]; languages: string[]; provinces: Record<string, string>; rate: { min: number; max: number }; max_mb: number; areas: { key: string; name: string; icon: string }[]; careers: { slug: string; title: string }[] }
interface Payload { profile: Profile; options: Options }

const LANG: Record<string, string> = { en: 'English', zu: 'isiZulu', xh: 'isiXhosa', af: 'Afrikaans', st: 'Sesotho', tn: 'Setswana', nso: 'Sepedi', ts: 'Xitsonga', ss: 'siSwati', ve: 'Tshivenda', nr: 'isiNdebele' };
const STATUS: Record<string, { tone: 'info' | 'success' | 'warning' | 'error'; text: string }> = {
    draft: { tone: 'info', text: 'Complete the four steps, then send your application.' },
    submitted: { tone: 'info', text: 'Application sent. The Lumora team is checking your documents and demo lesson, usually within 5 working days.' },
    changes_requested: { tone: 'warning', text: 'Lumora asked for changes. See the note below, update what’s needed and send again.' },
    approved: { tone: 'success', text: 'You’re approved to teach on Lumora. Set your hours below; learners can book you in them.' },
    rejected: { tone: 'error', text: 'Your application was not approved.' },
    suspended: { tone: 'error', text: 'Your teaching on Lumora is paused. Please contact support.' },
};
const STEPS = ['About you', 'What you teach', 'Documents', 'Demo lesson'];
// Sprint 20A: mentors apply in the same portal, with their own steps and wording.
const MENTOR_STEPS = ['About you', 'What you can talk about', 'Documents', 'Intro call'];
const MENTOR_STATUS: Record<string, string> = {
    draft: 'Complete the four steps, then send your application.',
    submitted: 'Application sent. The Lumora team is checking your documents and will set up a short intro call, usually within 5 working days.',
    approved: 'You’re approved to mentor on Lumora. Learners aged 13–18 can find you. Set your free times below.',
    suspended: 'Your mentoring on Lumora is paused. Please contact support.',
};

/**
 * The teacher portal (Sprint 16B), the same steps as the app: profile, what
 * you teach and your rate, four vetting documents, a demo lesson link, then
 * send. Documents are encrypted and only Lumora's vetting team can open them.
 */
export default function Apply({ name, kind = 'teacher' }: { name: string; kind?: 'teacher' | 'mentor' }) {
    const mentor = kind === 'mentor';
    const steps = mentor ? MENTOR_STEPS : STEPS;
    const [careerPick, setCareerPick] = useState('');
    const [data, setData] = useState<Payload | null>(null);
    const [form, setForm] = useState<Profile | null>(null);
    const [step, setStep] = useState(0);
    const [error, setError] = useState<string | null>(null);
    const [saved, setSaved] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const load = (p: Payload) => { setData(p); setForm(p.profile); };
    useEffect(() => { void api<{ data: Payload }>('GET', '/api/v1/teacher/profile').then((r) => load(r.data)); }, []);

    const editable = !!form && ['draft', 'changes_requested'].includes(form.status);
    const run = async (task: () => Promise<void>) => {
        setBusy(true);
        setError(null);
        setSaved(null);
        try { await task(); } catch (e) { setError(e instanceof Error ? e.message : String(e)); } finally { setBusy(false); }
    };
    const save = (next?: number) => run(async () => {
        if (!form) return;
        const r = await api<{ data: Payload }>('PUT', '/api/v1/teacher/profile', {
            display_name: form.display_name, bio: form.bio, subjects: form.subjects, grades: form.grades, languages: form.languages, province: form.province,
            hourly_rate: form.hourly_rate, sace_number: form.sace_number, demo_url: form.demo_url, demo_notes: form.demo_notes,
            ...(mentor ? { job_title: form.job_title, organisation: form.organisation, areas: form.areas, careers: form.careers, volunteer: form.volunteer } : {}),
        });
        load(r.data);
        setSaved('Saved.');
        if (next !== undefined) setStep(next);
    });
    const upload = (kind: string, file: File) => run(async () => {
        const body = new FormData();
        body.append('file', file);
        load((await api<{ data: Payload }>('POST', `/api/v1/teacher/documents/${kind}`, body)).data);
    });
    const submit = () => run(async () => { load((await api<{ data: Payload }>('POST', '/api/v1/teacher/submit')).data); });
    const toggle = (list: string[], v: string) => (list.includes(v) ? list.filter((x) => x !== v) : [...list, v]);

    return (
        <>
            <Head title={mentor ? 'Mentor on Lumora' : 'Teach on Lumora'} />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="sticky top-0 z-10 border-b border-lumora-line bg-white/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-4xl items-center justify-between gap-4 px-5">
                        <span className="flex items-center gap-3"><Logo size={30} /><span className="font-display font-extrabold">{mentor ? 'Mentor on Lumora' : 'Teach on Lumora'}</span></span>
                        <div className="flex items-center gap-3">
                            <span className="hidden text-sm font-bold md:inline">{name}</span>
                            <button type="button" onClick={() => router.post('/sign-out')} className="rounded-full px-3 py-2 text-sm font-bold text-lumora-muted ring-1 ring-lumora-line">Sign out</button>
                        </div>
                    </div>
                </header>
                <main id="lm-main" className="mx-auto max-w-4xl space-y-6 px-5 py-8">
                    {data && form && (
                        <>
                            <Alert tone={STATUS[form.status]?.tone ?? 'info'}>{(mentor ? MENTOR_STATUS[form.status] : undefined) ?? STATUS[form.status]?.text}</Alert>
                            {form.status === 'approved' && <Teaching />}
                            {form.decision_note && ['changes_requested', 'rejected', 'suspended'].includes(form.status) && <Card><p className="font-bold">Note from Lumora</p><p>{form.decision_note}</p></Card>}
                            <Steps current={step + 1} total={steps.length} label={`Step ${step + 1} of ${steps.length}: ${steps[step]}`} />
                            <nav className="flex flex-wrap gap-2" aria-label="Application steps">
                                {steps.map((s, i) => (
                                    <button key={s} type="button" onClick={() => setStep(i)} aria-current={step === i ? 'step' : undefined}
                                        className={`rounded-full px-4 py-1 text-sm font-bold ${step === i ? 'bg-lumora-charcoal text-white' : 'bg-white ring-1 ring-lumora-line'}`}>{i + 1}. {s}</button>
                                ))}
                            </nav>
                            {error && <Alert tone="error">{error}</Alert>}
                            {saved && <p role="status" className="text-sm font-bold">{saved}</p>}

                            {step === 0 && (
                                <Card>
                                    <div className="space-y-4">
                                        <Field label="Name learners will see" htmlFor="dn"><TextInput id="dn" disabled={!editable} value={form.display_name ?? ''} maxLength={120} onChange={(e) => setForm({ ...form, display_name: e.target.value })} /></Field>
                                        {mentor && <Field label="What you do" htmlFor="jt" hint="For example: Civil engineer, Nurse, Graphic designer, Electrician, Final-year BCom student."><TextInput id="jt" disabled={!editable} value={form.job_title ?? ''} maxLength={120} onChange={(e) => setForm({ ...form, job_title: e.target.value })} /></Field>}
                                        {mentor && <Field label="Where you work or study (optional)" htmlFor="org"><TextInput id="org" disabled={!editable} value={form.organisation ?? ''} maxLength={120} onChange={(e) => setForm({ ...form, organisation: e.target.value || null })} /></Field>}
                                        <Field label={mentor ? 'Your story' : 'About you'} htmlFor="bio" hint={mentor ? 'How you got where you are, and what you wish you had known at 15. Up to 1,200 characters.' : 'Your teaching experience and how you help learners. Up to 1,200 characters.'}>
                                            <textarea id="bio" value={form.bio ?? ''} maxLength={1200} rows={5} onChange={(e) => setForm({ ...form, bio: e.target.value })} className="w-full rounded-2xl border-0 bg-white px-4 py-3 ring-1 ring-inset ring-lumora-line focus:ring-2 focus:ring-lumora-charcoal" />
                                        </Field>
                                        <Field label="Province" htmlFor="prov">
                                            <Select id="prov" disabled={!editable} value={form.province ?? ''} onChange={(e) => setForm({ ...form, province: e.target.value || null })}>
                                                <option value="">Choose…</option>
                                                {Object.entries(data.options.provinces).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                            </Select>
                                        </Field>
                                        {!mentor && <Field label="SACE registration number" htmlFor="sace" hint="South African Council for Educators. We check it against your certificate.">
                                            <TextInput id="sace" inputMode="numeric" disabled={!editable} value={form.sace_number ?? ''} maxLength={12} onChange={(e) => setForm({ ...form, sace_number: e.target.value.replace(/\D/g, '') })} />
                                        </Field>}
                                        <Button loading={busy} onClick={() => void save(1)}>Save and continue</Button>
                                    </div>
                                </Card>
                            )}

                            {step === 1 && mentor && (
                                <Card>
                                    <div className="space-y-5">
                                        <Chips title="Strength areas you can talk about (up to 4)" items={data.options.areas.map((a) => [a.key, `${a.icon} ${a.name}`])} value={form.areas} disabled={!editable} onToggle={(v) => setForm({ ...form, areas: toggle(form.areas, v).slice(0, 4) })} />
                                        <div>
                                            <p className="mb-2 font-bold">Careers you know well (up to 6)</p>
                                            <div className="flex flex-wrap gap-2">
                                                {form.careers.map((c) => <button key={c} type="button" onClick={() => setForm({ ...form, careers: form.careers.filter((x) => x !== c) })} className="rounded-full bg-lumora-yellow/40 px-3 py-1 text-sm font-bold ring-1 ring-lumora-charcoal">{data.options.careers.find((x) => x.slug === c)?.title ?? c} ✕</button>)}
                                            </div>
                                            {form.careers.length < 6 && (
                                                <div className="mt-2 flex gap-2">
                                                    <Select aria-label="Add a career" value={careerPick} onChange={(e) => setCareerPick(e.target.value)}>
                                                        <option value="">Choose a career…</option>
                                                        {data.options.careers.filter((c) => !form.careers.includes(c.slug)).map((c) => <option key={c.slug} value={c.slug}>{c.title}</option>)}
                                                    </Select>
                                                    <Button variant="ghost" disabled={!careerPick} onClick={() => { setForm({ ...form, careers: [...form.careers, careerPick] }); setCareerPick(''); }}>Add</Button>
                                                </div>
                                            )}
                                        </div>
                                        <Chips title="Languages you speak" items={data.options.languages.map((l) => [l, LANG[l] ?? l])} value={form.languages} onToggle={(v) => setForm({ ...form, languages: toggle(form.languages, v) })} />
                                        <fieldset>
                                            <legend className="mb-2 font-bold">Volunteer or paid</legend>
                                            <div className="flex flex-wrap gap-2">
                                                <button type="button" aria-pressed={form.volunteer} onClick={() => setForm({ ...form, volunteer: true, hourly_rate: null })} className={`rounded-2xl px-4 py-3 text-left text-sm ring-1 ${form.volunteer ? 'bg-lumora-yellow/40 ring-lumora-charcoal' : 'bg-white ring-lumora-line'}`}><b>Volunteer</b><br />Sessions are free for families.</button>
                                                <button type="button" aria-pressed={!form.volunteer} onClick={() => setForm({ ...form, volunteer: false })} className={`rounded-2xl px-4 py-3 text-left text-sm ring-1 ${!form.volunteer ? 'bg-lumora-yellow/40 ring-lumora-charcoal' : 'bg-white ring-lumora-line'}`}><b>Paid</b><br />Set an hourly rate; paid like lessons.</button>
                                            </div>
                                        </fieldset>
                                        {!form.volunteer && (
                                            <Field label={`Your rate per hour (R${data.options.rate.min}–R${data.options.rate.max})`} htmlFor="mrate" hint="A 30-minute session costs half.">
                                                <TextInput id="mrate" inputMode="numeric" value={form.hourly_rate ?? ''} onChange={(e) => setForm({ ...form, hourly_rate: e.target.value ? Number(e.target.value.replace(/\D/g, '')) : null })} />
                                            </Field>
                                        )}
                                        <Button loading={busy} onClick={() => void save(2)}>Save and continue</Button>
                                    </div>
                                </Card>
                            )}

                            {step === 1 && !mentor && (
                                <Card>
                                    <div className="space-y-5">
                                        <Chips title="Subjects (up to 8)" items={data.options.subjects.map((s) => [s.code, s.name])} value={form.subjects} disabled={!editable} onToggle={(v) => setForm({ ...form, subjects: toggle(form.subjects, v) })} />
                                        <Chips title="Grades" items={data.options.grades.map((g) => [g.code, g.name])} value={form.grades} disabled={!editable} onToggle={(v) => setForm({ ...form, grades: toggle(form.grades, v) })} />
                                        <Chips title="Languages you teach in" items={data.options.languages.map((l) => [l, LANG[l] ?? l])} value={form.languages} onToggle={(v) => setForm({ ...form, languages: toggle(form.languages, v) })} />
                                        <Field label={`Your rate per hour (R${data.options.rate.min}–R${data.options.rate.max})`} htmlFor="rate" hint="You can change it later. A 30-minute lesson costs half.">
                                            <TextInput id="rate" inputMode="numeric" value={form.hourly_rate ?? ''} onChange={(e) => setForm({ ...form, hourly_rate: e.target.value ? Number(e.target.value.replace(/\D/g, '')) : null })} />
                                        </Field>
                                        <Button loading={busy} onClick={() => void save(2)}>Save and continue</Button>
                                    </div>
                                </Card>
                            )}

                            {step === 2 && (
                                <Card>
                                    <p className="text-sm text-lumora-muted">PDF, JPG or PNG, up to {data.options.max_mb} MB each. Documents are encrypted and only Lumora’s vetting team can open them.</p>
                                    <ul className="mt-4 space-y-3">
                                        {form.documents.map((d) => <DocRow key={d.kind} doc={d} editable={editable} busy={busy} onFile={(f) => void upload(d.kind, f)} />)}
                                    </ul>
                                    <div className="mt-5"><Button onClick={() => setStep(3)}>Continue</Button></div>
                                </Card>
                            )}

                            {step === 3 && mentor && (
                                <Card>
                                    <div className="space-y-4">
                                        <p className="text-sm">After you send your application, a member of the Lumora team will set up a short video call (about 20 minutes) to get to know you and talk about keeping young people safe. We’ll contact you by email or phone.</p>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>Learners are aged 13–18, and every booking is approved by their parent.</li>
                                            <li>Sessions happen only in the Lumora room and are recorded. Never share phone numbers, emails or social media.</li>
                                            <li>After each session you write short notes and next steps for the learner.</li>
                                        </ul>
                                        {form.missing.length > 0 && editable && <Alert tone="warning">Still needed: {form.missing.join(', ')}.</Alert>}
                                        {editable && <Button loading={busy} disabled={form.missing.length > 0} onClick={() => void submit()}>Send my application</Button>}
                                    </div>
                                </Card>
                            )}

                            {step === 3 && !mentor && (
                                <Card>
                                    <div className="space-y-4">
                                        <p className="text-sm">Record a 5–10 minute lesson for one of your grades, as if a learner were with you. Upload it as an <b>unlisted</b> video (YouTube, Vimeo, Google Drive or OneDrive) and paste the link here.</p>
                                        <Field label="Demo lesson link" htmlFor="demo"><TextInput id="demo" type="url" disabled={!editable} value={form.demo_url ?? ''} placeholder="https://" onChange={(e) => setForm({ ...form, demo_url: e.target.value || null })} /></Field>
                                        <Field label="What the lesson covers (optional)" htmlFor="dnotes"><TextInput id="dnotes" disabled={!editable} value={form.demo_notes ?? ''} maxLength={500} onChange={(e) => setForm({ ...form, demo_notes: e.target.value || null })} /></Field>
                                        {editable && <Button variant="ghost" loading={busy} onClick={() => void save()}>Save</Button>}
                                        {form.missing.length > 0 && editable && <Alert tone="warning">Still needed: {form.missing.join(', ')}.</Alert>}
                                        {editable && <Button loading={busy} disabled={form.missing.length > 0} onClick={() => void submit()}>Send my application</Button>}
                                    </div>
                                </Card>
                            )}
                        </>
                    )}
                </main>
            </div>
        </>
    );
}

function Chips({ title, items, value, onToggle, disabled }: { title: string; items: [string, string][]; value: string[]; onToggle: (v: string) => void; disabled?: boolean }) {
    return (
        <fieldset>
            <legend className="mb-2 font-bold">{title}</legend>
            <div className="flex flex-wrap gap-2">
                {items.map(([k, label]) => (
                    <button key={k} type="button" disabled={disabled} aria-pressed={value.includes(k)} onClick={() => onToggle(k)}
                        className={`rounded-full px-3 py-1 text-sm font-bold ring-1 disabled:opacity-60 ${value.includes(k) ? 'bg-lumora-yellow/40 ring-lumora-charcoal' : 'bg-white ring-lumora-line'}`}>{label}</button>
                ))}
            </div>
        </fieldset>
    );
}

function DocRow({ doc, editable, busy, onFile }: { doc: Doc; editable: boolean; busy: boolean; onFile: (f: File) => void }) {
    const input = useRef<HTMLInputElement>(null);
    const badge: Record<string, ReactNode> = {
        pending: <span className="rounded-full bg-slate-100 px-2 text-xs font-bold">Waiting for check</span>,
        accepted: <span className="rounded-full bg-emerald-100 px-2 text-xs font-bold text-emerald-800">Accepted</span>,
        rejected: <span className="rounded-full bg-red-100 px-2 text-xs font-bold text-red-800">Please upload again</span>,
    };
    return (
        <li className="flex flex-wrap items-center gap-3 rounded-2xl bg-lumora-canvas p-3">
            <div className="min-w-0 flex-1">
                <p className="font-bold">{doc.label}</p>
                <p className="text-sm text-lumora-muted">{doc.uploaded ? `${doc.name} · ${Math.round((doc.size ?? 0) / 1024)} KB` : 'Not uploaded yet'} {doc.status && badge[doc.status]}</p>
                {doc.note && <p className="text-sm text-red-700">{doc.note}</p>}
            </div>
            {editable && (
                <>
                    <input ref={input} type="file" accept=".pdf,.jpg,.jpeg,.png" className="hidden" aria-label={`Upload ${doc.label}`} onChange={(e) => { const f = e.target.files?.[0]; if (f) onFile(f); e.target.value = ''; }} />
                    <Button variant="ghost" loading={busy} onClick={() => input.current?.click()}>{doc.uploaded ? 'Replace' : 'Upload'}</Button>
                </>
            )}
        </li>
    );
}

const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
interface Window { weekday: number; start: string; end: string }

/** Sprint 17A: an approved teacher's weekly hours (South African time) and lessons. */
function Teaching() {
    const [windows, setWindows] = useState<Window[]>([]);
    const [lessons, setLessons] = useState<LessonLists | null>(null);
    const [note, setNote] = useState<string | null>(null);
    const load = () => {
        void api<{ data: { windows: Window[] } }>('GET', '/api/v1/teacher/availability').then((r) => setWindows(r.data.windows));
        void api<{ data: LessonLists }>('GET', '/api/v1/teacher/lessons').then((r) => setLessons(r.data));
    };
    useEffect(load, []);
    const save = async () => {
        setNote(null);
        try {
            const r = await api<{ data: { windows: Window[] } }>('PUT', '/api/v1/teacher/availability', { windows });
            setWindows(r.data.windows);
            setNote('Hours saved.');
        } catch (e) { setNote(e instanceof Error ? e.message : String(e)); }
    };
    const cancel = async (l: LessonView) => {
        const reason = window.prompt('Why are you cancelling? The family gets their money back.');
        if (!reason) return;
        await api('POST', `/api/v1/teacher/lessons/${l.uuid}/cancel`, { reason });
        load();
    };
    const times = Array.from({ length: 33 }, (_, i) => `${String(6 + Math.floor(i / 2)).padStart(2, '0')}:${i % 2 ? '30' : '00'}`);
    return (
        <div className="grid gap-6 md:grid-cols-2">
            <Duty onAccepted={load} />
            <Earnings />
            <Card>
                <h2 className="font-display text-xl font-extrabold">Your weekly hours</h2>
                <p className="text-sm text-lumora-muted">South African time. Learners book 30 or 60 minutes inside these hours, at least 12 hours ahead.</p>
                <ul className="mt-3 space-y-2">
                    {windows.map((w, i) => (
                        <li key={i} className="flex flex-wrap items-center gap-2">
                            <Select aria-label="Day" value={w.weekday} onChange={(e) => setWindows(windows.map((x, j) => (j === i ? { ...x, weekday: Number(e.target.value) } : x)))}>
                                {DAYS.map((d, k) => <option key={d} value={k + 1}>{d}</option>)}
                            </Select>
                            <Select aria-label="From" value={w.start} onChange={(e) => setWindows(windows.map((x, j) => (j === i ? { ...x, start: e.target.value } : x)))}>{times.map((t) => <option key={t}>{t}</option>)}</Select>
                            <span>to</span>
                            <Select aria-label="To" value={w.end} onChange={(e) => setWindows(windows.map((x, j) => (j === i ? { ...x, end: e.target.value } : x)))}>{times.map((t) => <option key={t}>{t}</option>)}</Select>
                            <button type="button" className="text-sm underline" onClick={() => setWindows(windows.filter((_, j) => j !== i))}>Remove</button>
                        </li>
                    ))}
                </ul>
                <div className="mt-3 flex flex-wrap items-center gap-3">
                    <Button variant="ghost" onClick={() => setWindows([...windows, { weekday: 1, start: '16:00', end: '18:00' }])}>Add hours</Button>
                    <Button onClick={() => void save()}>Save hours</Button>
                    {note && <span role="status" className="text-sm font-bold">{note}</span>}
                </div>
            </Card>
            <Card>
                <h2 className="font-display text-xl font-extrabold">Lessons</h2>
                {lessons && lessons.upcoming.length === 0 && <p className="text-sm text-lumora-muted">No lessons booked yet.</p>}
                <ul className="mt-3 space-y-2">
                    {lessons?.upcoming.map((l) => (
                        <li key={l.uuid} className="rounded-2xl bg-lumora-canvas p-3">
                            <p className="font-bold">{lessonTime(l.starts_at)} · {l.minutes} min</p>
                            <p className="text-sm">{l.subject} with {l.learner.first_name} · R{rands(l.price_cents)}</p>
                            {l.note && <p className="text-sm text-lumora-muted">“{l.note}”</p>}
                            {l.lum_summary && <p className="text-sm text-lumora-muted">From Lum AI: {l.lum_summary}</p>}
                            {l.can_join ? <a href={`/teach/lessons/${l.uuid}/room`} className="my-1 mr-3 inline-block rounded-full bg-lumora-charcoal px-4 py-1.5 text-sm font-bold text-white">Join the lesson</a>
                                : l.status === 'confirmed' && <p className="text-xs text-lumora-muted">The room opens 10 minutes before the start.</p>}
                            {l.can_cancel && <button type="button" className="mt-1 text-xs font-bold underline" onClick={() => void cancel(l)}>Cancel</button>}
                        </li>
                    ))}
                </ul>
                {lessons && lessons.past.length > 0 && (
                    <>
                        <h3 className="mt-4 font-bold">Earlier · write notes</h3>
                        <p className="text-xs text-lumora-muted">After each session, write what you talked about and next steps. The learner and their parent read them. You can change them for 48 hours.</p>
                        <ul className="mt-2 space-y-2">
                            {lessons.past.filter((l) => !['cancelled', 'refunded', 'awaiting_parent'].includes(l.status)).slice(0, 10).map((l) => <PastSession key={l.uuid} l={l} onSaved={load} />)}
                        </ul>
                    </>
                )}
            </Card>
        </div>
    );
}

/** Sprint 20B: notes and next steps after a session, linked to Lumora careers or skills only. */
function PastSession({ l, onSaved }: { l: LessonView; onSaved: () => void }) {
    const [open, setOpen] = useState(false);
    const [summary, setSummary] = useState(l.notes?.summary ?? '');
    const [next, setNext] = useState(l.notes?.next_steps ?? '');
    const [links, setLinks] = useState(l.notes?.links ?? []);
    const [options, setOptions] = useState<{ type: 'career' | 'skill'; ref: string; title: string }[]>([]);
    const [pick, setPick] = useState('');
    const [error, setError] = useState<string | null>(null);
    useEffect(() => { if (open && options.length === 0) void api<{ data: { options: { note_links: { type: 'career' | 'skill'; ref: string; title: string }[] } } }>('GET', '/api/v1/teacher/profile').then((r) => setOptions(r.data.options.note_links)); }, [open, options.length]);
    const save = async () => {
        setError(null);
        try { await api('PUT', `/api/v1/teacher/lessons/${l.uuid}/notes`, { summary, next_steps: next || null, links }); setOpen(false); onSaved(); } catch (e) { setError(messageOf(e)); }
    };
    return (
        <li className="rounded-2xl bg-lumora-canvas p-3 text-sm">
            <p><b>{lessonTime(l.starts_at)}</b> · {l.subject} with {l.learner.first_name}</p>
            {l.notes && !open && <p className="mt-1 text-lumora-muted">Notes: {l.notes.summary}</p>}
            <button type="button" className="mt-1 text-xs font-bold underline" onClick={() => setOpen(!open)}>{l.notes ? 'Edit notes' : 'Write notes'}</button>
            {open && (
                <div className="mt-2 space-y-2">
                    <textarea aria-label="What you talked about" placeholder="What you talked about" value={summary} maxLength={2000} rows={3} onChange={(e) => setSummary(e.target.value)} className="w-full rounded-xl border border-lumora-line p-2" />
                    <textarea aria-label="Next steps for the learner" placeholder="Next steps for the learner" value={next} maxLength={1000} rows={2} onChange={(e) => setNext(e.target.value)} className="w-full rounded-xl border border-lumora-line p-2" />
                    <div className="flex flex-wrap gap-2">{links.map((k) => <button key={k.type + k.ref} type="button" onClick={() => setLinks(links.filter((x) => x !== k))} className="rounded-full bg-lumora-yellow/40 px-3 py-0.5 text-xs font-bold">{options.find((o) => o.ref === k.ref)?.title ?? k.ref} ✕</button>)}</div>
                    {links.length < 6 && (
                        <div className="flex gap-2">
                            <Select aria-label="Link a Lumora career or skill" value={pick} onChange={(e) => setPick(e.target.value)}>
                                <option value="">Link a Lumora career or skill…</option>
                                {options.map((o) => <option key={o.type + o.ref} value={`${o.type}:${o.ref}`}>{o.type === 'career' ? 'Career' : 'Skill'}: {o.title}</option>)}
                            </Select>
                            <Button variant="ghost" disabled={!pick} onClick={() => { const [type, ref] = pick.split(':') as ['career' | 'skill', string]; setLinks([...links, { type, ref }]); setPick(''); }}>Add</Button>
                        </div>
                    )}
                    {error && <Alert tone="error">{error}</Alert>}
                    <Button disabled={summary.trim().length < 10} onClick={() => void save()}>Save notes</Button>
                </div>
            )}
        </li>
    );
}

interface EarningsData { bank: { holder: string; bank: string; branch_code: string; account_type: string; last4: string } | null; waiting_cents: number; released_cents: number; payouts: { month: string; lessons: number; net_cents: number; status: string; paid_at: string | null }[] }

/** Sprint 17B: earnings after Lumora's commission, payouts and bank details (account number never shown again). */
function Earnings() {
    const [data, setData] = useState<EarningsData | null>(null);
    const [bank, setBank] = useState({ holder: '', bank: '', branch_code: '', account_type: 'savings', account_number: '' });
    const [editing, setEditing] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    useEffect(() => { void api<{ data: EarningsData }>('GET', '/api/v1/teacher/earnings').then((r) => setData(r.data)); }, []);
    const save = async () => {
        setNote(null);
        try {
            setData((await api<{ data: EarningsData }>('PUT', '/api/v1/teacher/bank', bank)).data);
            setEditing(false);
            setBank({ ...bank, account_number: '' });
            setNote('Bank details saved.');
        } catch (e) { setNote(e instanceof Error ? e.message : String(e)); }
    };
    if (!data) return null;
    return (
        <Card>
            <h2 className="font-display text-xl font-extrabold">Earnings</h2>
            <p className="text-sm text-lumora-muted">After Lumora’s commission. Lessons are released 48 hours after they end; payouts are paid by EFT early each month.</p>
            <div className="mt-3 grid grid-cols-2 gap-3">
                <div className="rounded-2xl bg-lumora-canvas p-3"><p className="text-xs font-bold text-lumora-muted">Waiting (48 hours)</p><p className="font-display text-2xl font-extrabold">R{rands(data.waiting_cents)}</p></div>
                <div className="rounded-2xl bg-lumora-canvas p-3"><p className="text-xs font-bold text-lumora-muted">Next payout</p><p className="font-display text-2xl font-extrabold">R{rands(data.released_cents)}</p></div>
            </div>
            {data.payouts.length > 0 && <ul className="mt-3 space-y-1 text-sm">{data.payouts.map((p) => <li key={p.month} className="flex justify-between"><span>{p.month} · {p.lessons} lessons</span><span>R{rands(p.net_cents)} · {p.status === 'paid' ? `paid ${p.paid_at}` : 'to be paid'}</span></li>)}</ul>}
            <h3 className="mt-4 font-bold">Bank account</h3>
            {data.bank && !editing ? (
                <p className="text-sm">{data.bank.holder} · {data.bank.bank} · {data.bank.account_type} ···{data.bank.last4} <button type="button" className="ml-2 underline" onClick={() => { setBank({ ...data.bank!, account_number: '' }); setEditing(true); }}>Change</button></p>
            ) : (
                <div className="mt-2 grid gap-2 sm:grid-cols-2">
                    <Field label="Account holder" htmlFor="bh"><TextInput id="bh" value={bank.holder} onChange={(e) => setBank({ ...bank, holder: e.target.value })} /></Field>
                    <Field label="Bank" htmlFor="bb"><TextInput id="bb" value={bank.bank} placeholder="e.g. Capitec" onChange={(e) => setBank({ ...bank, bank: e.target.value })} /></Field>
                    <Field label="Branch code" htmlFor="bc"><TextInput id="bc" inputMode="numeric" value={bank.branch_code} maxLength={6} onChange={(e) => setBank({ ...bank, branch_code: e.target.value.replace(/\D/g, '') })} /></Field>
                    <Field label="Account type" htmlFor="bt"><Select id="bt" value={bank.account_type} onChange={(e) => setBank({ ...bank, account_type: e.target.value })}><option value="savings">Savings</option><option value="cheque">Cheque / current</option><option value="transmission">Transmission</option></Select></Field>
                    <Field label="Account number" htmlFor="bn"><TextInput id="bn" inputMode="numeric" autoComplete="off" value={bank.account_number} maxLength={16} onChange={(e) => setBank({ ...bank, account_number: e.target.value.replace(/\D/g, '') })} /></Field>
                    <div className="self-end"><Button onClick={() => void save()}>Save bank details</Button></div>
                </div>
            )}
            {note && <p role="status" className="mt-2 text-sm font-bold">{note}</p>}
        </Card>
    );
}

/** Sprint 18A: Help Now duty. Requests appear while on duty; the first teacher to accept gets the session. */
function Duty({ onAccepted }: { onAccepted: () => void }) {
    const [duty, setDuty] = useState<TeacherDuty | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [reviews, setReviews] = useState<{ summary: TeacherRating; reviews: TeacherReview[] } | null>(null);
    const [replyFor, setReplyFor] = useState<number | null>(null);
    const [reply, setReply] = useState('');
    const load = () => void api<{ data: TeacherDuty }>('GET', '/api/v1/teacher/duty').then((r) => setDuty(r.data)).catch(() => undefined);
    useEffect(() => {
        load();
        void api<{ data: { summary: TeacherRating; reviews: TeacherReview[] } }>('GET', '/api/v1/teacher/reviews').then((r) => setReviews(r.data)).catch(() => undefined);
    }, []);
    useEffect(() => { if (!duty?.on_duty) return; const t = setInterval(load, 8000); return () => clearInterval(t); }, [duty?.on_duty]);
    if (!duty) return null;
    const toggle = () => void api<{ data: TeacherDuty }>('PUT', '/api/v1/teacher/duty', { on: !duty.on_duty }).then((r) => setDuty(r.data)).catch((e) => setError(messageOf(e)));
    const accept = async (uuid: string) => {
        setError(null);
        try {
            const r = await api<{ data: LessonView }>('POST', `/api/v1/teacher/help-requests/${uuid}/accept`);
            window.location.href = `/teach/lessons/${r.data.uuid}/room`;
            onAccepted();
        } catch (e) { setError(messageOf(e)); load(); }
    };
    return (
        <Card>
            <div className="flex items-center justify-between gap-3">
                <h2 className="font-display text-xl font-extrabold">⚡ Help Now</h2>
                <button type="button" role="switch" aria-checked={duty.on_duty} onClick={toggle} className={`rounded-full px-4 py-2 text-sm font-bold ${duty.on_duty ? 'bg-emerald-600 text-white' : 'bg-slate-100'}`}>
                    {duty.on_duty ? 'On duty' : "I'm on duty"}
                </button>
            </div>
            <p className="text-sm text-lumora-muted">{duty.on_duty && duty.until ? `Learners can ask you for 15-minute help until ${new Date(duty.until).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' })}. Keep this page open.` : 'Go on duty to get 15-minute Help Now sessions in your subjects. Duty ends after 4 hours.'}</p>
            {error && <p role="alert" className="mt-2 text-sm font-bold text-red-700">{error}</p>}
            {duty.on_duty && duty.requests.length === 0 && <p className="mt-3 text-sm">No one is asking right now.</p>}
            <ul className="mt-3 space-y-2">
                {duty.requests.map((r) => (
                    <li key={r.uuid} className="rounded-2xl bg-amber-50 p-3 ring-1 ring-amber-200">
                        <p className="font-bold">{r.subject} · Grade {r.grade} · {r.first_name}</p>
                        <p className="text-sm">“{r.question}”</p>
                        {r.lum_summary && <p className="text-sm text-lumora-muted">From Lum AI: {r.lum_summary}</p>}
                        <Button onClick={() => void accept(r.uuid)}>Accept · you earn R{rands(r.net_cents)}</Button>
                    </li>
                ))}
            </ul>
            {reviews && (
                <div className="mt-4 border-t border-lumora-line pt-3">
                    <h3 className="font-bold">Your ratings {reviews.summary.average !== null ? `· ★ ${reviews.summary.average.toFixed(1)} (${reviews.summary.count})` : `· ${reviews.summary.count} so far (shown from 3)`}</h3>
                    <ul className="mt-2 space-y-2 text-sm">
                        {reviews.reviews.filter((r) => r.comment).slice(0, 5).map((r) => (
                            <li key={r.id}>
                                <span style={{ color: '#F5B301' }}>{'★'.repeat(r.rating)}</span> “{r.comment}”
                                {r.reply ? <p className="text-lumora-muted">You replied: {r.reply}</p> : replyFor === r.id ? (
                                    <span className="mt-1 flex gap-2"><TextInput aria-label="Your reply" value={reply} maxLength={500} onChange={(e) => setReply(e.target.value)} /><Button onClick={() => void api<{ data: { reviews: TeacherReview[] } }>('POST', `/api/v1/teacher/reviews/${r.id}/reply`, { reply }).then((x) => { setReviews({ ...reviews, reviews: x.data.reviews }); setReplyFor(null); setReply(''); }).catch((e) => setError(messageOf(e)))}>Reply</Button></span>
                                ) : <button type="button" className="ml-2 underline" onClick={() => setReplyFor(r.id)}>Reply once</button>}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </Card>
    );
}
