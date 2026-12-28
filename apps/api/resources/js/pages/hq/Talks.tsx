import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

interface Row {
    uuid: string; title: string; about: string; speaker_name: string; speaker_title: string | null; speaker_org: string | null; careers_slugs: string[]; age_from: number; age_to: number;
    starts_at: string; minutes: number; capacity: number; status: string; state: string; registered: number; joined: number; peak: number; questions: number;
    recording_status: string | null; recording_hidden: boolean; views: number; sponsor: { name: string } | null;
}
interface Props { canEdit: boolean; talks: Row[]; careers: { slug: string; title: string }[]; speakerLink: { talk: string; url: string } | null }

const local = (iso: string) => new Date(iso).toLocaleString('sv-SE', { timeZone: 'Africa/Johannesburg' }).slice(0, 16).replace(' ', 'T');
const day = (iso: string) => new Date(iso).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Africa/Johannesburg' });

/** HQ → Career Talks (Sprint 22A): schedule talks, share the private speaker link, moderate live, recordings. */
export default function Talks({ canEdit, talks, careers, speakerLink }: Props) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;
    const [editing, setEditing] = useState<Row | null>(null);
    const blank: Row = { uuid: '', title: '', about: '', speaker_name: '', speaker_title: '', speaker_org: '', careers_slugs: [], age_from: 10, age_to: 18, starts_at: new Date(Date.now() + 7 * 864e5).toISOString(), minutes: 45, capacity: 500, status: 'draft', state: 'upcoming', registered: 0, joined: 0, peak: 0, questions: 0, recording_status: null, recording_hidden: false, views: 0, sponsor: null };
    return (
        <HqLayout title="Career Talks">
            <div className="max-w-6xl space-y-5">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <p className="max-w-3xl text-sm text-lumora-muted">Learners watch and listen only. The speaker joins with a private link (no account) and you moderate questions from the live page. Talks are recorded when the speaker joins.</p>
                    {canEdit && <Button onClick={() => setEditing(blank)}>New talk</Button>}
                </div>
                {flash?.status && <Alert tone="success">{flash.status}</Alert>}
                {speakerLink && <Alert tone="info">Speaker link (copy it now; it is shown once): <code className="break-all font-bold">{speakerLink.url}</code></Alert>}
                {editing && <Editor t={editing} careers={careers} onClose={() => setEditing(null)} />}
                {talks.map((t) => (
                    <Card key={t.uuid}>
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="font-display text-xl font-extrabold">{t.title} <span className="ml-1 rounded-full bg-slate-100 px-2 py-0.5 align-middle text-xs">{t.status}</span>{t.sponsor && <span className="ml-1 rounded-full bg-amber-100 px-2 py-0.5 align-middle text-xs">Sponsored: {t.sponsor.name}</span>}</h2>
                                <p className="text-sm text-lumora-muted">{t.speaker_name}{t.speaker_title ? `, ${t.speaker_title}` : ''}{t.speaker_org ? ` (${t.speaker_org})` : ''} · {day(t.starts_at)} · {t.minutes} min · ages {t.age_from}–{t.age_to}</p>
                                <p className="mt-1 text-sm">Registered {t.registered}/{t.capacity} · joined {t.joined} · peak {t.peak} · questions {t.questions} · recording {t.recording_status ?? '—'}{t.recording_status === 'ready' ? ` (${t.views} views${t.recording_hidden ? ', hidden' : ''})` : ''}</p>
                            </div>
                            <div className="flex flex-wrap gap-3 text-sm font-bold">
                                {t.status === 'scheduled' && <Link href={`/hq/talks/${t.uuid}/live`} className="underline">Live page</Link>}
                                {canEdit && !['ended', 'cancelled'].includes(t.status) && <button type="button" className="underline" onClick={() => setEditing(t)}>Edit</button>}
                                {canEdit && !['ended', 'cancelled'].includes(t.status) && <button type="button" className="underline" onClick={() => router.post(`/hq/talks/${t.uuid}/link`, {}, { preserveScroll: true })}>New speaker link</button>}
                                {canEdit && t.recording_status === 'ready' && <button type="button" className="underline" onClick={() => router.put(`/hq/talks/${t.uuid}/recording`, { hidden: !t.recording_hidden }, { preserveScroll: true })}>{t.recording_hidden ? 'Show recording' : 'Hide recording'}</button>}
                                {canEdit && t.status === 'scheduled' && <button type="button" className="underline" onClick={() => { if (window.confirm('Cancel this talk and tell registered learners?')) router.post(`/hq/talks/${t.uuid}/cancel`, {}, { preserveScroll: true }); }}>Cancel</button>}
                            </div>
                        </div>
                    </Card>
                ))}
            </div>
        </HqLayout>
    );
}

function Editor({ t, careers, onClose }: { t: Row; careers: { slug: string; title: string }[]; onClose: () => void }) {
    const [f, setF] = useState({ ...t, starts_at: local(t.starts_at) });
    const [pick, setPick] = useState('');
    const save = (status: string) => {
        const body = { title: f.title, about: f.about, speaker_name: f.speaker_name, speaker_title: f.speaker_title || null, speaker_org: f.speaker_org || null, careers: f.careers_slugs, age_from: f.age_from, age_to: f.age_to,
            starts_at: `${f.starts_at}:00+02:00`, minutes: f.minutes, capacity: f.capacity, status };
        if (t.uuid) router.put(`/hq/talks/${t.uuid}`, body as never, { preserveScroll: true, onSuccess: onClose });
        else router.post('/hq/talks', body as never, { preserveScroll: true, onSuccess: onClose });
    };
    const num = (v: string) => Number(v.replace(/\D/g, ''));
    return (
        <Card>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Title" htmlFor="tt"><TextInput id="tt" maxLength={160} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></Field>
                <Field label="Speaker’s name" htmlFor="ts"><TextInput id="ts" maxLength={120} value={f.speaker_name} onChange={(e) => setF({ ...f, speaker_name: e.target.value })} /></Field>
                <Field label="Speaker’s job" htmlFor="tj"><TextInput id="tj" maxLength={120} value={f.speaker_title ?? ''} onChange={(e) => setF({ ...f, speaker_title: e.target.value })} /></Field>
                <Field label="Organisation" htmlFor="to"><TextInput id="to" maxLength={120} value={f.speaker_org ?? ''} onChange={(e) => setF({ ...f, speaker_org: e.target.value })} /></Field>
            </div>
            <Field label="About the talk" htmlFor="ta"><textarea id="ta" rows={3} maxLength={2000} value={f.about} onChange={(e) => setF({ ...f, about: e.target.value })} className="block w-full rounded-xl border border-lumora-line p-2" /></Field>
            <div className="mt-2 flex flex-wrap gap-2">{f.careers_slugs.map((c) => <button key={c} type="button" onClick={() => setF({ ...f, careers_slugs: f.careers_slugs.filter((x) => x !== c) })} className="rounded-full bg-lumora-yellow/40 px-3 py-0.5 text-xs font-bold">{careers.find((x) => x.slug === c)?.title ?? c} ✕</button>)}</div>
            {f.careers_slugs.length < 4 && <div className="mt-2 flex gap-2"><Select aria-label="Link a career" value={pick} onChange={(e) => setPick(e.target.value)}><option value="">Link a career…</option>{careers.filter((c) => !f.careers_slugs.includes(c.slug)).map((c) => <option key={c.slug} value={c.slug}>{c.title}</option>)}</Select><Button variant="ghost" disabled={!pick} onClick={() => { setF({ ...f, careers_slugs: [...f.careers_slugs, pick] }); setPick(''); }}>Add</Button></div>}
            <div className="mt-3 grid gap-3 sm:grid-cols-5">
                <Field label="Starts" htmlFor="tst"><TextInput id="tst" type="datetime-local" value={f.starts_at} onChange={(e) => setF({ ...f, starts_at: e.target.value })} /></Field>
                <Field label="Minutes (30–90)" htmlFor="tm"><TextInput id="tm" inputMode="numeric" value={String(f.minutes)} onChange={(e) => setF({ ...f, minutes: num(e.target.value) })} /></Field>
                <Field label="Ages from" htmlFor="taf"><TextInput id="taf" inputMode="numeric" value={String(f.age_from)} onChange={(e) => setF({ ...f, age_from: num(e.target.value) })} /></Field>
                <Field label="Ages to" htmlFor="tat"><TextInput id="tat" inputMode="numeric" value={String(f.age_to)} onChange={(e) => setF({ ...f, age_to: num(e.target.value) })} /></Field>
                <Field label="Places" htmlFor="tc"><TextInput id="tc" inputMode="numeric" value={String(f.capacity)} onChange={(e) => setF({ ...f, capacity: num(e.target.value) })} /></Field>
            </div>
            <div className="mt-3 flex flex-wrap gap-3">
                <Button variant="ghost" onClick={() => save('draft')}>Save as draft</Button>
                <Button onClick={() => save('scheduled')}>Save and open registration</Button>
                <button type="button" className="text-sm underline" onClick={onClose}>Cancel</button>
            </div>
        </Card>
    );
}
