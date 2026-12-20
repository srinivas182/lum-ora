import { router } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, Select, TextInput } from '../../components/ui';

interface SchoolRow { uuid: string; name: string; emis_number: string | null; province: string | null; district: string | null; seats: number; used: number; classes: number; licence_ends_on: string; status: 'active' | 'suspended'; licensed: boolean; staff: { name: string; email: string; role: string }[]; invitations: { email: string; role: string; expires_at: string }[] }
interface Props { schools: SchoolRow[]; provinces: Record<string, string> }

const blank = { name: '', emis_number: '', province: '', district: '', seats: 30, licence_ends_on: '', status: 'active' as const };

/** HQ → Schools (Sprint 10D): licences by seats and end date, and the first school admin. HQ never sees learner names here. */
export default function Schools({ schools, provinces }: Props) {
    const [adding, setAdding] = useState(false);
    return (
        <HqLayout title="Schools">
            <div className="max-w-6xl space-y-6">
                <p className="text-lumora-muted">Schools pay for School Hub by places. Families link their own child with a class code and consent; schools never create learner accounts. A paused or ended licence stops new links but never touches a learner’s own data.</p>
                {!adding && <Button onClick={() => setAdding(true)}>Add a school</Button>}
                {adding && <SchoolForm school={blank} provinces={provinces} onDone={() => setAdding(false)} />}
                {schools.length === 0 && !adding && <Card><p className="text-lumora-muted">No schools yet. Add the pilot schools when Lumora shares the list.</p></Card>}
                {schools.map((s) => <SchoolCard key={s.uuid} s={s} provinces={provinces} />)}
            </div>
        </HqLayout>
    );
}

function SchoolCard({ s, provinces }: { s: SchoolRow; provinces: Record<string, string> }) {
    const [editing, setEditing] = useState(false);
    const [email, setEmail] = useState('');
    const [error, setError] = useState<string>();
    if (editing) return <SchoolForm school={{ ...s, emis_number: s.emis_number ?? '', province: s.province ?? '', district: s.district ?? '' }} uuid={s.uuid} provinces={provinces} onDone={() => setEditing(false)} />;
    const tone = !s.licensed ? 'bg-red-100 text-red-800' : s.used >= s.seats ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-800';
    return (
        <Card className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-display text-xl font-extrabold">{s.name}</h2>
                    <p className="text-sm text-lumora-muted">{[s.emis_number && `EMIS ${s.emis_number}`, s.district, s.province && provinces[s.province]].filter(Boolean).join(' · ') || 'No EMIS or district yet'}</p>
                </div>
                <span className={`rounded-full px-3 py-1 text-xs font-bold ${tone}`}>{s.status === 'suspended' ? 'Paused' : s.licensed ? 'Active' : 'Licence ended'}</span>
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                <p><span className="block text-xs font-bold uppercase text-lumora-muted">Places used</span><b className="text-lg">{s.used} of {s.seats}</b></p>
                <p><span className="block text-xs font-bold uppercase text-lumora-muted">Classes</span><b className="text-lg">{s.classes}</b></p>
                <p><span className="block text-xs font-bold uppercase text-lumora-muted">Licence until</span><b className="text-lg">{s.licence_ends_on}</b></p>
            </div>
            <div>
                <h3 className="text-sm font-bold">School staff</h3>
                {s.staff.length === 0 && s.invitations.length === 0 && <p className="text-sm text-lumora-muted">No school admin yet.</p>}
                <ul className="text-sm">
                    {s.staff.map((u) => <li key={u.email}>{u.name} · {u.email} · {u.role === 'school_admin' ? 'School admin' : 'Educator'}</li>)}
                    {s.invitations.map((i) => <li key={i.email} className="text-lumora-muted">{i.email} · invited, waiting</li>)}
                </ul>
            </div>
            <div className="flex flex-wrap items-end gap-2">
                <Field label="Invite a school admin" htmlFor={`invite-${s.uuid}`} error={error}><TextInput id={`invite-${s.uuid}`} type="email" placeholder="principal@school.co.za" value={email} onChange={(e) => setEmail(e.target.value)} /></Field>
                <Button onClick={() => router.post(`/hq/schools/${s.uuid}/invite`, { email }, { preserveScroll: true, onSuccess: () => { setEmail(''); setError(undefined); }, onError: (e) => setError(e.email) })}>Invite</Button>
                <Button variant="ghost" onClick={() => setEditing(true)}>Edit licence</Button>
            </div>
        </Card>
    );
}

function SchoolForm({ school, uuid, provinces, onDone }: { school: typeof blank | (Omit<typeof blank, 'status'> & { status: 'active' | 'suspended' }); uuid?: string; provinces: Record<string, string>; onDone: () => void }) {
    const [form, setForm] = useState(school);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = () => {
        const opts = { preserveScroll: true, onSuccess: onDone, onError: (e: Record<string, string>) => setErrors(e) };
        if (uuid) router.put(`/hq/schools/${uuid}`, { ...form }, opts);
        else router.post('/hq/schools', { ...form }, opts);
    };
    return (
        <Card className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-3">
                <Field label="School name" htmlFor="s-name" error={errors.name}><TextInput id="s-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
                <Field label="EMIS number (optional)" htmlFor="s-emis" error={errors.emis_number}><TextInput id="s-emis" value={form.emis_number} onChange={(e) => setForm({ ...form, emis_number: e.target.value })} /></Field>
                <Field label="Province" htmlFor="s-prov"><Select id="s-prov" value={form.province} onChange={(e) => setForm({ ...form, province: e.target.value })}><option value="">Choose</option>{Object.entries(provinces).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                <Field label="District (optional)" htmlFor="s-dist"><TextInput id="s-dist" value={form.district} onChange={(e) => setForm({ ...form, district: e.target.value })} /></Field>
                <Field label="Places (learners)" htmlFor="s-seats" error={errors.seats}><TextInput id="s-seats" type="number" min={1} value={form.seats} onChange={(e) => setForm({ ...form, seats: Number(e.target.value) })} /></Field>
                <Field label="Licence until" htmlFor="s-ends" error={errors.licence_ends_on}><TextInput id="s-ends" type="date" value={form.licence_ends_on} onChange={(e) => setForm({ ...form, licence_ends_on: e.target.value })} /></Field>
                {uuid && <Field label="Status" htmlFor="s-status"><Select id="s-status" value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value as 'active' | 'suspended' })}><option value="active">Active</option><option value="suspended">Paused</option></Select></Field>}
            </div>
            <div className="flex gap-2"><Button onClick={save}>Save school</Button><Button variant="ghost" onClick={onDone}>Cancel</Button></div>
        </Card>
    );
}
