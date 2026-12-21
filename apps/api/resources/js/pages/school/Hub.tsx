import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Alert, Button, Card, Field, Logo, Select, TextInput } from '../../components/ui';

interface ClassRow { uuid: string; name: string; grade: string | null; grade_id: number | null; code: string; educator: { id: number; name: string | null } | null; learners: { uuid: string; name: string; grade: string | null; joined_at: string }[] }
interface Props {
    school: { uuid: string; name: string; seats: number; used: number; licence_ends_on: string; licensed: boolean };
    schools: { uuid: string; name: string }[];
    role: 'school_admin' | 'school_educator';
    classes: ClassRow[];
    grades: { id: number; name: string }[];
    staff: { id: number; name: string; email: string; role: string; me: boolean }[];
    educators: { id: number; name: string }[];
    invitations: { id: number; email: string; role: string; expires_at: string }[];
}

/**
 * School Hub (Sprint 10D): classes with codes, seats and licence, and staff.
 * Families link their own child with the class code; schools never create
 * learners. Progress, weak topics and engagement dashboards arrive in Sprint 11.
 */
export default function Hub(props: Props) {
    const { school, schools, role, classes } = props;
    const { auth, flash } = usePage<{ auth: { name: string; roles: string[] } | null; flash: { status?: string | null; error?: string | null } }>().props;
    const admin = role === 'school_admin';
    const [tab, setTab] = useState<'classes' | 'staff'>('classes');
    const full = school.used >= school.seats;

    return (
        <>
            <Head title={`${school.name} · School Hub`} />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="sticky top-0 z-10 border-b border-lumora-line bg-white/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-5">
                        <div className="flex items-center gap-3"><Logo size={30} /><span className="hidden font-display font-extrabold sm:inline">School Hub</span></div>
                        <div className="flex items-center gap-3">
                            {schools.length > 1 && (
                                <Select aria-label="School" value={school.uuid} onChange={(e) => router.post(`/school/switch/${e.target.value}`)}>
                                    {schools.map((s) => <option key={s.uuid} value={s.uuid}>{s.name}</option>)}
                                </Select>
                            )}
                            {auth?.roles.includes('parent') && <Link href="/parent" className="text-sm font-bold underline">My family</Link>}
                            <span className="hidden text-sm font-bold md:inline">{auth?.name}</span>
                            <button type="button" onClick={() => router.post('/sign-out')} className="rounded-full px-3 py-2 text-sm font-bold text-lumora-muted ring-1 ring-lumora-line">Sign out</button>
                        </div>
                    </div>
                </header>
                <main className="mx-auto max-w-6xl space-y-6 px-5 py-8">
                    {flash.status && <Alert tone="success">{flash.status}</Alert>}
                    {flash.error && <Alert tone="error">{flash.error}</Alert>}
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-sm font-bold uppercase tracking-wide text-lumora-muted">{admin ? 'School admin' : 'Educator'}</p>
                            <h1 className="font-display text-4xl font-extrabold tracking-tight">{school.name}</h1>
                        </div>
                        <div className="flex gap-3">
                            <Stat label="Learners linked" value={`${school.used} of ${school.seats}`} warn={full} />
                            <Stat label="Licence until" value={new Date(school.licence_ends_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })} warn={!school.licensed} />
                        </div>
                    </div>
                    {!school.licensed && <Alert tone="warning">This school’s licence has ended or is paused, so families can’t link new learners. Lumora will be in touch about renewing.</Alert>}
                    {full && school.licensed && <Alert tone="warning">All places are used. Ask Lumora for more places before sharing more class codes.</Alert>}

                    {admin && (
                        <div role="tablist" aria-label="School Hub" className="inline-flex rounded-full bg-white p-1 ring-1 ring-lumora-line">
                            {(['classes', 'staff'] as const).map((t) => (
                                <button key={t} role="tab" aria-selected={tab === t} type="button" onClick={() => setTab(t)} className={`rounded-full px-5 py-2 font-display text-sm font-bold ${tab === t ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted'}`}>
                                    {t === 'classes' ? `Classes (${classes.length})` : `Staff (${props.staff.length})`}
                                </button>
                            ))}
                        </div>
                    )}

                    {tab === 'classes' ? (
                        <div className="space-y-4">
                            {admin && <NewClass grades={props.grades} educators={props.educators} />}
                            {classes.length === 0 && <Card><p className="text-lumora-muted">{admin ? 'Add your first class, then share its code with families.' : 'No classes are assigned to you yet. Your school admin can assign you to a class.'}</p></Card>}
                            {classes.map((c) => <ClassCard key={c.uuid} c={c} admin={admin} grades={props.grades} educators={props.educators} />)}
                        </div>
                    ) : (
                        <Staff {...props} />
                    )}
                    <p className="text-sm text-lumora-muted">Open a class to see progress, weak topics and time on Lumora. Schools never see private chats, payments or a learner’s family details.</p>
                </main>
            </div>
        </>
    );
}

function Stat({ label, value, warn = false }: { label: string; value: string; warn?: boolean }) {
    return (
        <div className={`rounded-2xl px-4 py-3 ring-1 ${warn ? 'bg-amber-50 ring-amber-300' : 'bg-white ring-lumora-line'}`}>
            <p className="text-xs font-bold uppercase tracking-wide text-lumora-muted">{label}</p>
            <p className="font-display text-xl font-extrabold">{value}</p>
        </div>
    );
}

function NewClass({ grades, educators }: { grades: Props['grades']; educators: Props['educators'] }) {
    const [open, setOpen] = useState(false);
    if (!open) return <Button onClick={() => setOpen(true)}>Add a class</Button>;
    return <ClassForm grades={grades} educators={educators} onDone={() => setOpen(false)} />;
}

function ClassForm({ c, grades, educators, onDone }: { c?: ClassRow; grades: Props['grades']; educators: Props['educators']; onDone: () => void }) {
    const [form, setForm] = useState({ name: c?.name ?? '', grade_id: c?.grade_id ? String(c.grade_id) : '', educator_id: c?.educator?.id ? String(c.educator.id) : '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = () => {
        const body = { name: form.name, grade_id: form.grade_id ? Number(form.grade_id) : null, educator_id: form.educator_id ? Number(form.educator_id) : null };
        const opts = { preserveScroll: true, onSuccess: onDone, onError: (e: Record<string, string>) => setErrors(e) };
        if (c) router.put(`/school/classes/${c.uuid}`, body, opts);
        else router.post('/school/classes', body, opts);
    };
    return (
        <Card className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-3">
                <Field label="Class name" htmlFor={`name-${c?.uuid ?? 'new'}`} error={errors.name}><TextInput id={`name-${c?.uuid ?? 'new'}`} placeholder="e.g. Grade 7B" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
                <Field label="Grade" htmlFor={`grade-${c?.uuid ?? 'new'}`}><Select id={`grade-${c?.uuid ?? 'new'}`} value={form.grade_id} onChange={(e) => setForm({ ...form, grade_id: e.target.value })}><option value="">Mixed or not set</option>{grades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</Select></Field>
                <Field label="Educator" htmlFor={`edu-${c?.uuid ?? 'new'}`} error={errors.educator}><Select id={`edu-${c?.uuid ?? 'new'}`} value={form.educator_id} onChange={(e) => setForm({ ...form, educator_id: e.target.value })}><option value="">Not assigned</option>{educators.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}</Select></Field>
            </div>
            <div className="flex gap-2"><Button onClick={save}>Save class</Button><Button variant="ghost" onClick={onDone}>Cancel</Button></div>
        </Card>
    );
}

function ClassCard({ c, admin, grades, educators }: { c: ClassRow; admin: boolean; grades: Props['grades']; educators: Props['educators'] }) {
    const [editing, setEditing] = useState(false);
    const [copied, setCopied] = useState(false);
    if (editing) return <ClassForm c={c} grades={grades} educators={educators} onDone={() => setEditing(false)} />;
    const copy = () => { void navigator.clipboard?.writeText(c.code).then(() => { setCopied(true); setTimeout(() => setCopied(false), 1500); }); };
    return (
        <Card className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 className="font-display text-2xl font-extrabold">{c.name}</h2>
                    <p className="text-sm text-lumora-muted">{c.grade ?? 'Mixed grades'} · {c.educator?.name ?? 'No educator yet'} · {c.learners.length} {c.learners.length === 1 ? 'learner' : 'learners'}</p>
                </div>
                <div className="flex items-center gap-2">
                    <div className="rounded-2xl bg-lumora-yellow/40 px-4 py-2 text-center">
                        <p className="text-[11px] font-bold uppercase tracking-wide text-lumora-muted">Class code</p>
                        <p className="font-mono text-2xl font-extrabold tracking-[0.25em]" aria-label={`Class code ${c.code.split('').join(' ')}`}>{c.code}</p>
                    </div>
                    <div className="flex flex-col gap-1">
                        <button type="button" onClick={copy} className="rounded-full px-3 py-1 text-xs font-bold ring-1 ring-lumora-line">{copied ? 'Copied' : 'Copy'}</button>
                        {admin && <button type="button" onClick={() => { if (window.confirm('Make a new code? The old one stops working. Learners already linked stay.')) router.post(`/school/classes/${c.uuid}/code`, {}, { preserveScroll: true }); }} className="rounded-full px-3 py-1 text-xs font-bold ring-1 ring-lumora-line">New code</button>}
                    </div>
                </div>
            </div>
            <p className="text-sm text-lumora-muted">Families open their child’s page in Lumora, choose <b>Link to a school</b>, and enter this code. They see your school and class name before they agree.</p>
            {c.learners.length > 0 && (
                <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    {c.learners.map((l) => <li key={l.uuid} className="flex items-center justify-between rounded-xl bg-lumora-canvas px-3 py-2 text-sm"><span className="font-bold">{l.name}</span><span className="text-lumora-muted">{l.grade ?? ''}</span></li>)}
                </ul>
            )}
            <div className="flex flex-wrap gap-4">
                <Link href={`/school/classes/${c.uuid}/view`} className="rounded-xl bg-lumora-charcoal px-4 py-2 text-sm font-bold text-white">Open progress</Link>
                {admin && <button type="button" onClick={() => setEditing(true)} className="text-sm font-bold underline">Edit class</button>}
            </div>
        </Card>
    );
}

function Staff({ staff, invitations }: Props) {
    const [form, setForm] = useState({ email: '', role: 'school_educator' });
    const [error, setError] = useState<string>();
    return (
        <div className="space-y-4">
            <Card className="space-y-3">
                <h2 className="font-display text-xl font-extrabold">Invite staff</h2>
                <div className="grid gap-3 sm:grid-cols-[2fr_1fr_auto] sm:items-end">
                    <Field label="Work email" htmlFor="invite-email" error={error}><TextInput id="invite-email" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></Field>
                    <Field label="Role" htmlFor="invite-role"><Select id="invite-role" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}><option value="school_educator">Educator</option><option value="school_admin">School admin</option></Select></Field>
                    <Button onClick={() => router.post('/school/staff/invitations', form, { preserveScroll: true, onSuccess: () => { setForm({ ...form, email: '' }); setError(undefined); }, onError: (e) => setError(e.email ?? e.role) })}>Send invitation</Button>
                </div>
                {invitations.length > 0 && (
                    <ul className="space-y-1 text-sm">
                        {invitations.map((i) => <li key={i.id} className="flex items-center justify-between rounded-xl bg-lumora-canvas px-3 py-2"><span>{i.email} · {i.role === 'school_admin' ? 'School admin' : 'Educator'} · waiting</span><button type="button" className="font-bold underline" onClick={() => router.delete(`/school/staff/invitations/${i.id}`, { preserveScroll: true })}>Cancel</button></li>)}
                    </ul>
                )}
            </Card>
            <Card>
                <ul className="divide-y divide-lumora-line">
                    {staff.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                            <span><b>{s.name}</b>{s.me ? ' (you)' : ''}<span className="block text-sm text-lumora-muted">{s.email} · {s.role === 'school_admin' ? 'School admin' : 'Educator'}</span></span>
                            {!s.me && <button type="button" className="text-sm font-bold text-red-700 underline" onClick={() => { if (window.confirm(`Remove ${s.name} from School Hub?`)) router.delete(`/school/staff/${s.id}`, { preserveScroll: true }); }}>Remove</button>}
                        </li>
                    ))}
                </ul>
            </Card>
        </div>
    );
}
