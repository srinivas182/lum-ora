import { router } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, TextInput } from '../../components/ui';

interface Doc { kind: string; label: string; uploaded: boolean; id: number | null; name: string | null; status: string | null; note: string | null }
interface Supervisor { id: number; name: string; job_title: string | null; work_phone: string | null; status: string; documents: Doc[] }
interface Current { uuid: string; name: string; type: string; registration_number: string | null; province: string | null; town: string | null; website: string | null; about: string | null; status: string; decision_note: string | null; documents: Doc[]; supervisors: Supervisor[]; people: { name: string; email: string | null; role: string }[] }
interface Row { uuid: string; name: string; type: string; province: string | null; status: string; submitted_at: string | null; pending_supervisors: number }
interface Listing { uuid: string; type: string; title: string; description: string | null; partner: string | null; partner_uuid: string | null; supervisor: string | null; supervisor_status: string | null; min_age: number; max_age: number; virtual: boolean; town: string | null; address?: string | null; flexible: boolean; starts_on: string | null; ends_on: string | null; days: number | null; day_start: string | null; day_end: string | null; places: number | null; closes_on: string | null; careers: { title: string }[] }
interface Props { show: string; counts: Record<string, number>; partners: Row[]; current: Current | null; listings: Listing[]; types: Record<string, string> }

const TABS = [['submitted', 'To review'], ['approved', 'Approved'], ['changes_requested', 'Changes asked'], ['suspended', 'Suspended'], ['all', 'All']];

/** HQ → Partners (Sprint 21A): vet partner organisations and their supervisors, and check every listing before learners see it. */
export default function Partners({ show, counts, partners, current, listings, types }: Props) {
    const [note, setNote] = useState('');
    const keep = { preserveScroll: true };
    return (
        <HqLayout title="Partners">
            <div className="max-w-6xl space-y-5">
                <p className="text-lumora-muted">Check the registration matches the name, the workplace address is real and the safety agreement is signed. Every supervisor needs an ID and a police clearance less than 6 months old. Only approved partners can publish, and each listing is checked here first. Opening a document is logged.</p>
                {listings.length > 0 && (
                    <Card>
                        <h2 className="font-display text-xl font-extrabold">Listings to check ({listings.length})</h2>
                        <ul className="mt-2 divide-y divide-lumora-line">
                            {listings.map((l) => (
                                <li key={l.uuid} className="py-3 text-sm">
                                    <p className="font-bold">{l.title} · {l.partner}</p>
                                    <p>{l.type === 'internship' ? 'Internship' : 'Job shadowing'} · ages {l.min_age}–{l.max_age} · {l.virtual ? 'Virtual' : `${l.town} (${l.address})`} · {l.flexible ? 'flexible in the holidays' : `${l.starts_on} to ${l.ends_on}`} · {l.days} days, {l.day_start}–{l.day_end} · {l.places} places · closes {l.closes_on}</p>
                                    <p>Supervisor: {l.supervisor} ({l.supervisor_status}) · Careers: {l.careers.map((c) => c.title).join(', ') || '—'}</p>
                                    <p className="mt-1 whitespace-pre-line text-lumora-muted">{l.description}</p>
                                    <ListingDecision uuid={l.uuid} />
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
                <div className="flex flex-wrap gap-2">
                    {TABS.map(([k, label]) => <button key={k} type="button" onClick={() => router.get('/hq/partners', { show: k })} className={`rounded-full px-3 py-1.5 text-sm font-bold ${show === k ? 'bg-lumora-charcoal text-white' : 'bg-white ring-1 ring-lumora-line'}`}>{label}{counts[k] ? ` · ${counts[k]}` : ''}</button>)}
                </div>
                <div className="grid gap-5 lg:grid-cols-[18rem_1fr]">
                    <Card>
                        {partners.length === 0 && <p className="text-sm text-lumora-muted">Nothing here.</p>}
                        <ul className="space-y-1">{partners.map((p) => (
                            <li key={p.uuid}><button type="button" onClick={() => router.get('/hq/partners', { show, p: p.uuid }, keep)} className={`w-full rounded-xl px-3 py-2 text-left text-sm ${current?.uuid === p.uuid ? 'bg-lumora-yellow/40' : 'hover:bg-lumora-canvas'}`}>
                                <span className="block font-bold">{p.name}</span><span className="text-lumora-muted">{types[p.type]} · {p.province} · {p.status}{p.pending_supervisors ? ` · ${p.pending_supervisors} supervisor(s) to check` : ''}</span>
                            </button></li>
                        ))}</ul>
                    </Card>
                    {current ? (
                        <Card>
                            <h2 className="font-display text-2xl font-extrabold">{current.name}</h2>
                            <p className="text-sm text-lumora-muted">{types[current.type]} · {current.registration_number ?? 'no registration number'} · {current.town}, {current.province} · {current.website ?? 'no website'} · {current.status}</p>
                            {current.about && <p className="mt-2 text-sm">{current.about}</p>}
                            <p className="mt-2 text-sm">People: {current.people.map((p) => `${p.name} (${p.email}, ${p.role})`).join('; ')}</p>
                            <h3 className="mt-4 font-bold">Organisation documents</h3>
                            <ul className="mt-2 space-y-2">{current.documents.map((d) => <DocReview key={d.kind} d={d} />)}</ul>
                            <h3 className="mt-4 font-bold">Supervisors</h3>
                            <ul className="mt-2 space-y-3">
                                {current.supervisors.map((s) => (
                                    <li key={s.id} className="rounded-2xl bg-lumora-canvas p-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="font-bold">{s.name}{s.job_title ? ` · ${s.job_title}` : ''} · {s.work_phone} · {s.status}</p>
                                            <div className="flex gap-2">
                                                <Button variant="ghost" onClick={() => router.put(`/hq/partners/supervisors/${s.id}`, { status: 'approved' }, keep)}>Approve</Button>
                                                <button type="button" className="text-sm underline" onClick={() => router.put(`/hq/partners/supervisors/${s.id}`, { status: 'rejected' }, keep)}>Reject</button>
                                            </div>
                                        </div>
                                        <ul className="mt-2 space-y-2">{s.documents.map((d) => <DocReview key={d.kind} d={d} />)}</ul>
                                    </li>
                                ))}
                            </ul>
                            <h3 className="mt-5 font-bold">Decision</h3>
                            <Field label="Note to the partner (needed for changes, rejection or suspension)" htmlFor="pnote"><TextInput id="pnote" value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} /></Field>
                            <div className="mt-2 flex flex-wrap gap-2">
                                <Button onClick={() => router.put(`/hq/partners/${current.uuid}/decision`, { decision: 'approve', note }, keep)}>Approve</Button>
                                <Button variant="ghost" onClick={() => router.put(`/hq/partners/${current.uuid}/decision`, { decision: 'changes', note }, keep)}>Ask for changes</Button>
                                <Button variant="ghost" onClick={() => router.put(`/hq/partners/${current.uuid}/decision`, { decision: 'reject', note }, keep)}>Reject</Button>
                                {current.status === 'approved' && <Button variant="ghost" onClick={() => router.put(`/hq/partners/${current.uuid}/decision`, { decision: 'suspend', note }, keep)}>Suspend</Button>}
                            </div>
                        </Card>
                    ) : <Card><p className="text-sm text-lumora-muted">Choose a partner.</p></Card>}
                </div>
            </div>
        </HqLayout>
    );
}

function DocReview({ d }: { d: Doc }) {
    const [why, setWhy] = useState('');
    return (
        <li className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white p-2 text-sm ring-1 ring-lumora-line">
            <div><p className="font-bold">{d.label}</p><p className="text-lumora-muted">{d.uploaded ? d.name : 'Not uploaded'} {d.status ? `· ${d.status}` : ''}{d.note ? ` · ${d.note}` : ''}</p></div>
            {d.id && (
                <div className="flex flex-wrap items-center gap-2">
                    <a href={`/hq/partners/documents/${d.id}`} target="_blank" rel="noreferrer" className="font-bold underline">Open</a>
                    <Button variant="ghost" onClick={() => router.put(`/hq/partners/documents/${d.id}`, { status: 'accepted' }, { preserveScroll: true })}>Accept</Button>
                    <TextInput aria-label="Why rejected" placeholder="Why rejected" value={why} onChange={(e) => setWhy(e.target.value)} className="w-40" />
                    <button type="button" disabled={!why} className="underline disabled:opacity-40" onClick={() => router.put(`/hq/partners/documents/${d.id}`, { status: 'rejected', note: why }, { preserveScroll: true })}>Reject</button>
                </div>
            )}
        </li>
    );
}

function ListingDecision({ uuid }: { uuid: string }) {
    const [note, setNote] = useState('');
    return (
        <div className="mt-2 flex flex-wrap items-center gap-2">
            <Button onClick={() => router.put(`/hq/partners/listings/${uuid}`, { decision: 'approve' }, { preserveScroll: true })}>Publish</Button>
            <TextInput aria-label="What to change" placeholder="What to change" value={note} maxLength={500} onChange={(e) => setNote(e.target.value)} className="w-64" />
            <Button variant="ghost" disabled={!note} onClick={() => router.put(`/hq/partners/listings/${uuid}`, { decision: 'changes', note }, { preserveScroll: true })}>Send back</Button>
        </div>
    );
}
