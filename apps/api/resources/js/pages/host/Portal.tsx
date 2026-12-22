import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Alert, Button, Card, Field, Logo, Select, TextInput } from '../../components/ui';

interface Doc { kind: string; label: string; uploaded: boolean; name: string | null; status: string | null; note: string | null }
interface Supervisor { id: number; name: string; job_title: string | null; work_phone: string | null; status: string; documents: Doc[] }
interface PartnerView {
    uuid: string; name: string; type: string; registration_number: string | null; province: string | null; town: string | null; website: string | null; about: string | null;
    status: string; decision_note: string | null; documents: Doc[]; supervisors: Supervisor[]; people: { name: string; email: string | null; role: string }[]; missing: string[];
}
interface Listing {
    uuid: string; type: string; title: string; description: string | null; careers: { slug: string; title: string }[]; min_age: number; max_age: number; grades: string[]; province: string | null; town: string | null;
    virtual: boolean; flexible: boolean; starts_on: string | null; ends_on: string | null; days: number | null; day_start: string | null; day_end: string | null; places: number | null; closes_on: string | null;
    bring: string | null; status: string; review_note: string | null; address?: string | null; partner_supervisor_id?: number | null; supervisor?: string | null;
}
interface Options { types: Record<string, string>; listing_types: Record<string, string>; provinces: Record<string, string>; careers: { slug: string; title: string }[]; min_age: Record<string, number>; max_days: number; day: [string, string] }
interface Application { uuid: string; listing: string; listing_title: string; status: string; sent_at: string | null; first_name: string; grade: string; age: number; province: string | null; motivation: string; cv: Record<string, unknown> | null; host_note: string | null; offer_note: string | null }
interface Props { partner: PartnerView; listings: Listing[]; applications: Application[]; options: Options; me: { name: string; owner: boolean } }

const STATUS: Record<string, { tone: 'info' | 'success' | 'warning' | 'error'; text: string }> = {
    draft: { tone: 'info', text: 'Tell us about your organisation, name the supervisors who will meet learners, upload the documents, then send your application.' },
    submitted: { tone: 'info', text: 'Application sent. The Lumora team is checking your documents and supervisors, usually within 5 working days.' },
    changes_requested: { tone: 'warning', text: 'Lumora asked for changes.' },
    approved: { tone: 'success', text: 'You’re approved to host. Publish job shadowing and internships below; Lumora checks each listing before learners see it.' },
    rejected: { tone: 'error', text: 'Your application wasn’t approved.' },
    suspended: { tone: 'error', text: 'Hosting on Lumora is paused. Your listings are closed. Please contact support.' },
};
const BADGE: Record<string, string> = { pending: 'bg-slate-100', accepted: 'bg-emerald-100 text-emerald-800', approved: 'bg-emerald-100 text-emerald-800', rejected: 'bg-red-100 text-red-800', draft: 'bg-slate-100', in_review: 'bg-amber-100 text-amber-800', changes_requested: 'bg-amber-100 text-amber-800', published: 'bg-emerald-100 text-emerald-800', closed: 'bg-slate-100' };
const LABEL: Record<string, string> = { pending: 'Waiting for Lumora', accepted: 'Accepted', approved: 'Approved', rejected: 'Please upload again', draft: 'Draft', in_review: 'Lumora is checking', changes_requested: 'Changes asked', published: 'Live', closed: 'Closed' };
const Badge = ({ s }: { s: string | null }) => (s ? <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${BADGE[s] ?? 'bg-slate-100'}`}>{LABEL[s] ?? s}</span> : null);
const keep = { preserveScroll: true };

/**
 * Host on Lumora (Sprint 21A), website only. Partner organisations are vetted
 * (documents and named supervisors) before they can publish job shadowing and
 * internships, and every listing follows Lumora's safety rules.
 */
export default function Portal({ partner, listings, applications, options }: Props) {
    const { errors, flash } = usePage<{ errors: Record<string, string>; flash?: { status?: string } }>().props;
    const editable = ['draft', 'changes_requested'].includes(partner.status);
    const [org, setOrg] = useState({ name: partner.name, type: partner.type, registration_number: partner.registration_number ?? '', province: partner.province ?? '', town: partner.town ?? '', website: partner.website ?? '', about: partner.about ?? '' });
    const [sup, setSup] = useState({ name: '', job_title: '', work_phone: '' });
    const [person, setPerson] = useState({ name: '', email: '' });
    const [editing, setEditing] = useState<Listing | null>(null);
    const upload = (kind: string, file: File, supervisor?: number) => router.post(`/host/documents/${kind}`, { file, ...(supervisor ? { supervisor_id: supervisor } : {}) }, { ...keep, forceFormData: true });
    const approved = partner.status === 'approved';

    return (
        <>
            <Head title="Host on Lumora" />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="sticky top-0 z-10 border-b border-lumora-line bg-white/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-5xl items-center justify-between px-5">
                        <span className="flex items-center gap-3"><Logo size={30} /><span className="font-display font-extrabold">Host on Lumora</span></span>
                        <button type="button" onClick={() => router.post('/sign-out')} className="rounded-full px-3 py-2 text-sm font-bold text-lumora-muted ring-1 ring-lumora-line">Sign out</button>
                    </div>
                </header>
                <main className="mx-auto max-w-5xl space-y-5 px-5 py-8">
                    <div>
                        <h1 className="font-display text-3xl font-extrabold">{partner.name || 'Your organisation'}</h1>
                        <p className="text-lumora-muted">Job shadowing and internships for learners aged 14–18, with every parent’s approval.</p>
                    </div>
                    <Alert tone={STATUS[partner.status]?.tone ?? 'info'}>{STATUS[partner.status]?.text}{partner.decision_note && !approved ? ` ${partner.decision_note}` : ''}</Alert>
                    {flash?.status && <Alert tone="success">{flash.status}</Alert>}
                    {Object.keys(errors ?? {}).length > 0 && <Alert tone="error">{Object.values(errors).join(' ')}</Alert>}

                    {approved && (
                        <Card>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="font-display text-2xl font-extrabold">Listings</h2>
                                <Button onClick={() => setEditing(blankListing(partner, options))}>New listing</Button>
                            </div>
                            {editing && <ListingEditor key={editing.uuid || 'new'} l={editing} partner={partner} options={options} onClose={() => setEditing(null)} />}
                            {listings.length === 0 && !editing && <p className="mt-3 text-sm text-lumora-muted">No listings yet.</p>}
                            <ul className="mt-3 divide-y divide-lumora-line">
                                {listings.map((l) => (
                                    <li key={l.uuid} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <div>
                                            <p className="font-bold">{l.title} <Badge s={l.status} /></p>
                                            <p className="text-sm text-lumora-muted">{options.listing_types[l.type]} · ages {l.min_age}–{l.max_age} · {l.virtual ? 'Virtual' : l.town} · {l.flexible ? 'flexible in the holidays' : `${l.starts_on} to ${l.ends_on}`} · {l.places} places · closes {l.closes_on}</p>
                                            {l.review_note && l.status === 'changes_requested' && <p className="text-sm font-bold text-amber-800">Lumora: {l.review_note}</p>}
                                        </div>
                                        <div className="flex gap-3 text-sm font-bold">
                                            {l.status !== 'closed' && <button type="button" className="underline" onClick={() => setEditing(l)}>Edit</button>}
                                            {l.status !== 'closed' && <button type="button" className="underline" onClick={() => router.post(`/host/listings/${l.uuid}/close`, {}, keep)}>Close</button>}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    {approved && <Applications apps={applications} />}

                    <Card>
                        <h2 className="font-display text-2xl font-extrabold">Organisation</h2>
                        <div className="mt-3 grid gap-3 sm:grid-cols-2">
                            <Field label="Name" htmlFor="on"><TextInput id="on" disabled={!editable} value={org.name} maxLength={160} onChange={(e) => setOrg({ ...org, name: e.target.value })} /></Field>
                            <Field label="Type" htmlFor="ot"><Select id="ot" disabled={!editable} value={org.type} onChange={(e) => setOrg({ ...org, type: e.target.value })}>{Object.entries(options.types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                            <Field label="Registration number (optional)" htmlFor="or" hint="CIPC, NPO or other"><TextInput id="or" disabled={!editable} value={org.registration_number} maxLength={40} onChange={(e) => setOrg({ ...org, registration_number: e.target.value })} /></Field>
                            <Field label="Website (optional)" htmlFor="ow"><TextInput id="ow" disabled={!editable} value={org.website} maxLength={190} onChange={(e) => setOrg({ ...org, website: e.target.value })} /></Field>
                            <Field label="Province" htmlFor="op"><Select id="op" disabled={!editable} value={org.province} onChange={(e) => setOrg({ ...org, province: e.target.value })}><option value="">Choose…</option>{Object.entries(options.provinces).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                            <Field label="Town or city" htmlFor="oc"><TextInput id="oc" disabled={!editable} value={org.town} maxLength={80} onChange={(e) => setOrg({ ...org, town: e.target.value })} /></Field>
                        </div>
                        <Field label="About you (optional)" htmlFor="oa"><textarea id="oa" disabled={!editable} rows={3} maxLength={1200} value={org.about} onChange={(e) => setOrg({ ...org, about: e.target.value })} className="block w-full rounded-xl border border-lumora-line p-2" /></Field>
                        {editable && <Button className="mt-3" onClick={() => router.put('/host/profile', org, keep)}>Save</Button>}

                        <h3 className="mt-6 font-bold">Documents</h3>
                        <ul className="mt-2 space-y-2">{partner.documents.map((d) => <DocRow key={d.kind} d={d} disabled={!editable} onFile={(f) => upload(d.kind, f)} />)}</ul>
                        <p className="mt-2 text-xs text-lumora-muted">PDF, JPG or PNG up to 8 MB. Documents are encrypted and only the Lumora vetting team can open them. <a className="underline" href="/docs/lumora-host-safety-agreement.pdf">Download the safety agreement</a>.</p>
                    </Card>

                    <Card>
                        <h2 className="font-display text-2xl font-extrabold">Supervisors</h2>
                        <p className="text-sm text-lumora-muted">Everyone who will meet learners. Each needs ID and a police clearance not older than 6 months. Their work phone is shared only with a parent once a place is offered.</p>
                        <ul className="mt-3 space-y-3">
                            {partner.supervisors.map((s) => (
                                <li key={s.id} className="rounded-2xl bg-lumora-canvas p-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="font-bold">{s.name}{s.job_title ? ` · ${s.job_title}` : ''} <Badge s={s.status} /></p>
                                        {s.status !== 'approved' && <button type="button" className="text-sm underline" onClick={() => router.delete(`/host/supervisors/${s.id}`, keep)}>Remove</button>}
                                    </div>
                                    <ul className="mt-2 space-y-2">{s.documents.map((d) => <DocRow key={d.kind} d={d} disabled={s.status === 'approved' || !(editable || approved)} onFile={(f) => upload(d.kind, f, s.id)} />)}</ul>
                                </li>
                            ))}
                        </ul>
                        {(editable || approved) && (
                            <div className="mt-3 grid gap-2 sm:grid-cols-[1fr_1fr_12rem_auto] sm:items-end">
                                <Field label="Name" htmlFor="sn"><TextInput id="sn" value={sup.name} maxLength={120} onChange={(e) => setSup({ ...sup, name: e.target.value })} /></Field>
                                <Field label="Job title" htmlFor="sj"><TextInput id="sj" value={sup.job_title} maxLength={120} onChange={(e) => setSup({ ...sup, job_title: e.target.value })} /></Field>
                                <Field label="Work phone" htmlFor="sp"><TextInput id="sp" inputMode="tel" value={sup.work_phone} maxLength={20} onChange={(e) => setSup({ ...sup, work_phone: e.target.value })} /></Field>
                                <Button variant="ghost" disabled={!sup.name || !sup.work_phone} onClick={() => router.post('/host/supervisors', sup, { ...keep, onSuccess: () => setSup({ name: '', job_title: '', work_phone: '' }) })}>Add</Button>
                            </div>
                        )}
                    </Card>

                    <Card>
                        <h2 className="font-display text-2xl font-extrabold">People</h2>
                        <ul className="mt-2 text-sm">{partner.people.map((p) => <li key={p.email}>{p.name} · {p.email} · {p.role}</li>)}</ul>
                        <div className="mt-3 grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                            <Field label="Colleague’s name" htmlFor="pn"><TextInput id="pn" value={person.name} onChange={(e) => setPerson({ ...person, name: e.target.value })} /></Field>
                            <Field label="Work email" htmlFor="pe"><TextInput id="pe" type="email" value={person.email} onChange={(e) => setPerson({ ...person, email: e.target.value })} /></Field>
                            <Button variant="ghost" disabled={!person.name || !person.email} onClick={() => router.post('/host/people', person, { ...keep, onSuccess: () => setPerson({ name: '', email: '' }) })}>Add colleague</Button>
                        </div>
                    </Card>

                    {editable && (
                        <Card>
                            <h2 className="font-display text-2xl font-extrabold">Send your application</h2>
                            {partner.missing.length > 0 ? <Alert tone="warning">Still needed: {partner.missing.join(', ')}.</Alert> : <p className="text-sm">Everything is in. By sending, you confirm the safety agreement applies to every placement.</p>}
                            <Button className="mt-3" disabled={partner.missing.length > 0} onClick={() => router.post('/host/submit', {}, keep)}>Send to Lumora</Button>
                        </Card>
                    )}
                </main>
            </div>
        </>
    );
}

const APP_LABEL: Record<string, string> = { sent: 'New', shortlisted: 'Shortlisted', offered: 'Place offered', accepted: 'Accepted by the parent', declined: 'Declined by the parent', not_selected: 'Not this time', withdrawn: 'Withdrawn' };

/** Sprint 21B: applications. The host sees first name, grade, age, province, the motivation and the CV, never contact details. */
function Applications({ apps }: { apps: Application[] }) {
    return (
        <Card>
            <h2 className="font-display text-2xl font-extrabold">Applications</h2>
            <p className="text-sm text-lumora-muted">A parent has approved every application here. Offer a place with the practical details (when and where to arrive, who to ask for); the parent receives them with your address and supervisor and accepts or declines.</p>
            {apps.length === 0 && <p className="mt-3 text-sm text-lumora-muted">No applications yet.</p>}
            <ul className="mt-3 space-y-3">{apps.map((a) => <AppRow key={a.uuid} a={a} />)}</ul>
        </Card>
    );
}

function AppRow({ a }: { a: Application }) {
    const [note, setNote] = useState('');
    const [cv, setCv] = useState(false);
    const go = (decision: string) => router.put(`/host/applications/${a.uuid}`, { decision, note: note || null }, { preserveScroll: true, onSuccess: () => setNote('') });
    const doc = a.cv as { headline?: string; strengths?: string[]; subjects?: { name: string; mark: number | null }[]; projects?: { title: string }[]; badges?: string[]; activities?: { title: string; where?: string | null }[] } | null;
    return (
        <li className="rounded-2xl bg-lumora-canvas p-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-bold">{[a.first_name, a.grade ? `Grade ${a.grade}` : null, `age ${a.age}`, a.province].filter(Boolean).join(' · ')}</p>
                <span className="rounded-full bg-white px-2 py-0.5 text-xs font-bold ring-1 ring-lumora-line">{APP_LABEL[a.status] ?? a.status}</span>
            </div>
            <p className="text-lumora-muted">{a.listing_title}</p>
            <p className="mt-2">“{a.motivation}”</p>
            {doc && <button type="button" className="mt-1 text-xs font-bold underline" onClick={() => setCv(!cv)}>{cv ? 'Hide CV' : 'Show Lumora CV'}</button>}
            {doc && cv && (
                <div className="mt-2 space-y-1 rounded-xl bg-white p-2 text-xs">
                    {doc.headline && <p className="font-bold">{doc.headline}</p>}
                    {doc.strengths?.length ? <p>Strengths: {doc.strengths.join(', ')}</p> : null}
                    {doc.subjects?.length ? <p>Subjects: {doc.subjects.map((x) => `${x.name}${x.mark !== null ? ` ${x.mark}%` : ''}`).join(', ')}</p> : null}
                    {doc.projects?.length ? <p>Projects: {doc.projects.map((x) => x.title).join(', ')}</p> : null}
                    {doc.activities?.length ? <p>Activities: {doc.activities.map((x) => x.title).join(', ')}</p> : null}
                    {doc.badges?.length ? <p>Badges: {doc.badges.join(', ')}</p> : null}
                    {!doc.headline && !doc.strengths?.length && !doc.subjects?.length && !doc.projects?.length && !doc.activities?.length && !doc.badges?.length && <p className="text-lumora-muted">The learner’s CV has nothing to show yet.</p>}
                </div>
            )}
            {a.offer_note && <p className="mt-1 text-xs">Your details for the parent: {a.offer_note}</p>}
            {['sent', 'shortlisted', 'offered'].includes(a.status) && (
                <div className="mt-2 flex flex-wrap items-center gap-2">
                    {a.status === 'sent' && <Button variant="ghost" onClick={() => go('shortlist')}>Shortlist</Button>}
                    {a.status !== 'offered' && <TextInput aria-label="Details for the parent or a kind note" placeholder="Details for the parent (for an offer), or a kind note" value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} className="min-w-[18rem] flex-1" />}
                    {a.status !== 'offered' && <Button disabled={!note} onClick={() => go('offer')}>Offer a place</Button>}
                    <button type="button" className="text-sm underline" onClick={() => go('not_selected')}>Not this time</button>
                </div>
            )}
        </li>
    );
}

function DocRow({ d, disabled, onFile }: { d: Doc; disabled: boolean; onFile: (f: File) => void }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white p-2 ring-1 ring-lumora-line">
            <div className="text-sm"><p className="font-bold">{d.label}</p><p className="text-lumora-muted">{d.uploaded ? d.name : 'Not uploaded yet'} <Badge s={d.status} />{d.note ? ` · ${d.note}` : ''}</p></div>
            {!disabled && d.status !== 'accepted' && (
                <label className="cursor-pointer rounded-full bg-lumora-charcoal px-3 py-1.5 text-xs font-bold text-white">{d.uploaded ? 'Replace' : 'Upload'}
                    <input type="file" accept=".pdf,.jpg,.jpeg,.png" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) onFile(f); }} />
                </label>
            )}
        </li>
    );
}

function blankListing(p: PartnerView, o: Options): Listing {
    return { uuid: '', type: 'job_shadowing', title: '', description: '', careers: [], min_age: o.min_age.job_shadowing ?? 14, max_age: 18, grades: [], province: p.province, town: p.town, virtual: false, flexible: false,
        starts_on: null, ends_on: null, days: 5, day_start: '08:00', day_end: '15:00', places: 2, closes_on: null, bring: '', status: 'draft', review_note: null, address: '', partner_supervisor_id: p.supervisors.find((s) => s.status === 'approved')?.id ?? null };
}

function ListingEditor({ l, partner, options, onClose }: { l: Listing; partner: PartnerView; options: Options; onClose: () => void }) {
    const [f, setF] = useState({ ...l, careers: l.careers.map((c) => c.slug), gradesText: l.grades.join(', ') });
    const [pick, setPick] = useState('');
    const save = (send: boolean) => {
        const body = { ...f, grades: f.gradesText.split(',').map((g) => g.trim()).filter(Boolean), send };
        if (l.uuid) router.put(`/host/listings/${l.uuid}`, body as never, { ...keep, onSuccess: onClose });
        else router.post('/host/listings', body as never, { ...keep, onSuccess: onClose });
    };
    const area = 'block w-full rounded-xl border border-lumora-line p-2';
    return (
        <div className="mt-4 space-y-3 rounded-2xl bg-lumora-canvas p-4">
            <p className="text-sm font-bold">Lumora’s safety rules: a named, approved supervisor; daytime only ({options.day[0]}–{options.day[1]}); weekdays or school holidays; never overnight; at most {options.max_days} days. A learner is never alone with an unvetted adult.</p>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Type" htmlFor="lt"><Select id="lt" value={f.type} onChange={(e) => setF({ ...f, type: e.target.value, min_age: Math.max(f.min_age, options.min_age[e.target.value] ?? 14) })}>{Object.entries(options.listing_types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                <Field label="Title" htmlFor="ltt"><TextInput id="ltt" maxLength={200} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></Field>
            </div>
            <Field label="What learners will do" htmlFor="ld"><textarea id="ld" rows={4} maxLength={2000} className={area} value={f.description ?? ''} onChange={(e) => setF({ ...f, description: e.target.value })} /></Field>
            <div>
                <p className="text-sm font-bold">Careers (up to 4)</p>
                <div className="mt-1 flex flex-wrap gap-2">{f.careers.map((c) => <button key={c} type="button" onClick={() => setF({ ...f, careers: f.careers.filter((x) => x !== c) })} className="rounded-full bg-lumora-yellow/40 px-3 py-0.5 text-xs font-bold">{options.careers.find((x) => x.slug === c)?.title ?? c} ✕</button>)}</div>
                {f.careers.length < 4 && <div className="mt-2 flex gap-2"><Select aria-label="Add a career" value={pick} onChange={(e) => setPick(e.target.value)}><option value="">Choose a career…</option>{options.careers.filter((c) => !f.careers.includes(c.slug)).map((c) => <option key={c.slug} value={c.slug}>{c.title}</option>)}</Select><Button variant="ghost" disabled={!pick} onClick={() => { setF({ ...f, careers: [...f.careers, pick] }); setPick(''); }}>Add</Button></div>}
            </div>
            <div className="grid gap-3 sm:grid-cols-4">
                <Field label={`Youngest (≥ ${options.min_age[f.type]})`} htmlFor="la"><TextInput id="la" inputMode="numeric" value={String(f.min_age)} onChange={(e) => setF({ ...f, min_age: Number(e.target.value.replace(/\D/g, '')) })} /></Field>
                <Field label="Oldest" htmlFor="lb"><TextInput id="lb" inputMode="numeric" value={String(f.max_age)} onChange={(e) => setF({ ...f, max_age: Number(e.target.value.replace(/\D/g, '')) })} /></Field>
                <Field label="Grades (optional)" htmlFor="lg"><TextInput id="lg" placeholder="e.g. 10, 11" value={f.gradesText} onChange={(e) => setF({ ...f, gradesText: e.target.value })} /></Field>
                <Field label="Places" htmlFor="lp"><TextInput id="lp" inputMode="numeric" value={String(f.places ?? '')} onChange={(e) => setF({ ...f, places: Number(e.target.value.replace(/\D/g, '')) })} /></Field>
            </div>
            <Field label="Supervisor" htmlFor="ls"><Select id="ls" value={String(f.partner_supervisor_id ?? '')} onChange={(e) => setF({ ...f, partner_supervisor_id: Number(e.target.value) })}><option value="">Choose…</option>{partner.supervisors.filter((s) => s.status === 'approved').map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
            <label className="flex items-center gap-2 text-sm font-bold"><input type="checkbox" checked={f.virtual} onChange={(e) => setF({ ...f, virtual: e.target.checked })} /> Virtual (online in the Lumora room)</label>
            <div className="grid gap-3 sm:grid-cols-3">
                <Field label="Province" htmlFor="lpr"><Select id="lpr" value={f.province ?? ''} onChange={(e) => setF({ ...f, province: e.target.value })}>{Object.entries(options.provinces).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                {!f.virtual && <Field label="Town" htmlFor="lto"><TextInput id="lto" value={f.town ?? ''} maxLength={80} onChange={(e) => setF({ ...f, town: e.target.value })} /></Field>}
                {!f.virtual && <Field label="Workplace address (only for parents)" htmlFor="lad"><TextInput id="lad" value={f.address ?? ''} maxLength={300} onChange={(e) => setF({ ...f, address: e.target.value })} /></Field>}
            </div>
            <label className="flex items-center gap-2 text-sm font-bold"><input type="checkbox" checked={f.flexible} onChange={(e) => setF({ ...f, flexible: e.target.checked })} /> Flexible: any days in the school holidays</label>
            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {!f.flexible && <Field label="From" htmlFor="lf"><TextInput id="lf" type="date" value={f.starts_on ?? ''} onChange={(e) => setF({ ...f, starts_on: e.target.value })} /></Field>}
                {!f.flexible && <Field label="To" htmlFor="ltd"><TextInput id="ltd" type="date" value={f.ends_on ?? ''} onChange={(e) => setF({ ...f, ends_on: e.target.value })} /></Field>}
                <Field label="Days" htmlFor="ldy"><TextInput id="ldy" inputMode="numeric" value={String(f.days ?? '')} onChange={(e) => setF({ ...f, days: Number(e.target.value.replace(/\D/g, '')) })} /></Field>
                <Field label="Starts" htmlFor="lds"><TextInput id="lds" type="time" value={f.day_start ?? ''} onChange={(e) => setF({ ...f, day_start: e.target.value })} /></Field>
                <Field label="Ends" htmlFor="lde"><TextInput id="lde" type="time" value={f.day_end ?? ''} onChange={(e) => setF({ ...f, day_end: e.target.value })} /></Field>
                <Field label="Applications close" htmlFor="lc"><TextInput id="lc" type="date" value={f.closes_on ?? ''} onChange={(e) => setF({ ...f, closes_on: e.target.value })} /></Field>
            </div>
            <Field label="What to bring or wear (optional)" htmlFor="lbr"><TextInput id="lbr" maxLength={500} value={f.bring ?? ''} onChange={(e) => setF({ ...f, bring: e.target.value })} /></Field>
            <div className="flex flex-wrap gap-3">
                <Button variant="ghost" onClick={() => save(false)}>Save draft</Button>
                <Button onClick={() => save(true)}>Send to Lumora to check</Button>
                <button type="button" className="text-sm underline" onClick={onClose}>Cancel</button>
            </div>
        </div>
    );
}
