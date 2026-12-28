import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

interface Sp { uuid: string; kind: 'talk' | 'competition'; title: string; amount_cents: number; vat_cents: number; description: string; status: string; invoice_number: string | null; due_on: string | null; paid_at: string | null }
interface S { uuid: string; name: string; website: string | null; contact_name: string | null; contact_email: string | null; vat_number: string | null; address: string | null; status: string; logo: string | null; sponsorships: Sp[] }
interface Props { canEdit: boolean; sponsors: S[]; talks: { uuid: string; title: string }[]; competitions: { uuid: string; title: string }[]; totals: { invoiced: number; paid: number } }

const rand = (c: number) => `R${(c / 100).toLocaleString('en-ZA', { minimumFractionDigits: 2 })}`;
const BADGE: Record<string, string> = { draft: 'bg-slate-100', invoiced: 'bg-amber-100 text-amber-800', paid: 'bg-emerald-100 text-emerald-800', cancelled: 'bg-slate-100 text-slate-500' };

/** HQ → Sponsors (Sprint 22B): sponsors, sponsorships of Career Talks and competitions, invoices and privacy-safe reports. */
export default function Sponsors({ canEdit, sponsors, talks, competitions, totals }: Props) {
    const { flash, errors } = usePage<{ flash?: { status?: string }; errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<S | null>(null);
    const blank: S = { uuid: '', name: '', website: '', contact_name: '', contact_email: '', vat_number: '', address: '', status: 'active', logo: null, sponsorships: [] };
    return (
        <HqLayout title="Sponsors">
            <div className="max-w-6xl space-y-5">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <p className="max-w-3xl text-sm text-lumora-muted">Sponsors pay for Career Talks and competitions and are shown to learners as “Brought to you by …”. They receive counts only (anything below 5 shows as “fewer than 5”), never learner data. Outstanding: <b>{rand(totals.invoiced)}</b> · Paid: <b>{rand(totals.paid)}</b></p>
                    {canEdit && <Button onClick={() => setEditing(blank)}>New sponsor</Button>}
                </div>
                {flash?.status && <Alert tone="success">{flash.status}</Alert>}
                {Object.keys(errors ?? {}).length > 0 && <Alert tone="error">{Object.values(errors).join(' ')}</Alert>}
                {editing && <Editor s={editing} onClose={() => setEditing(null)} />}
                {sponsors.length === 0 && <Card><p className="text-sm text-lumora-muted">No sponsors yet.</p></Card>}
                {sponsors.map((s) => (
                    <Card key={s.uuid}>
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="flex items-center gap-3">
                                {s.logo ? <img src={s.logo} alt="" className="h-10 w-auto max-w-[8rem] object-contain" /> : <span className="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 font-bold">{s.name.slice(0, 1)}</span>}
                                <div>
                                    <h2 className="font-display text-xl font-extrabold">{s.name}{s.status !== 'active' && <span className="ml-2 rounded-full bg-slate-100 px-2 py-0.5 align-middle text-xs">inactive</span>}</h2>
                                    <p className="text-sm text-lumora-muted">{[s.contact_name, s.contact_email, s.website, s.vat_number ? `VAT ${s.vat_number}` : null].filter(Boolean).join(' · ') || 'No contact details yet'}</p>
                                </div>
                            </div>
                            {canEdit && <button type="button" className="text-sm font-bold underline" onClick={() => setEditing(s)}>Edit</button>}
                        </div>
                        <table className="mt-3 w-full text-left text-sm [&_td]:py-1 [&_td]:pr-3">
                            <tbody>
                                {s.sponsorships.map((sp) => (
                                    <tr key={sp.uuid} className="border-t border-lumora-line">
                                        <td>{sp.kind === 'talk' ? '🎤' : '🏆'} {sp.title}</td>
                                        <td>{rand(sp.amount_cents)}{sp.vat_cents > 0 ? ` (VAT ${rand(sp.vat_cents)})` : ''}</td>
                                        <td><span className={`rounded-full px-2 py-0.5 text-xs font-bold ${BADGE[sp.status]}`}>{sp.status}</span>{sp.invoice_number ? ` ${sp.invoice_number}` : ''}{sp.status === 'invoiced' && sp.due_on ? ` · due ${sp.due_on}` : ''}</td>
                                        <td className="text-right font-bold">
                                            <span className="inline-flex flex-wrap justify-end gap-3">
                                                {canEdit && sp.status === 'draft' && <button type="button" className="underline" onClick={() => router.put(`/hq/sponsorships/${sp.uuid}`, { action: 'invoice' }, { preserveScroll: true })}>Issue invoice</button>}
                                                {sp.invoice_number && <a className="underline" href={`/hq/sponsorships/${sp.uuid}/invoice`} target="_blank" rel="noreferrer">Invoice PDF</a>}
                                                {canEdit && sp.status === 'invoiced' && <button type="button" className="underline" onClick={() => router.put(`/hq/sponsorships/${sp.uuid}`, { action: 'paid' }, { preserveScroll: true })}>Mark paid</button>}
                                                <a className="underline" href={`/hq/sponsorships/${sp.uuid}/report`} target="_blank" rel="noreferrer">Report</a>
                                                <a className="underline" href={`/hq/sponsorships/${sp.uuid}/report?format=csv`}>CSV</a>
                                                {canEdit && ['draft', 'invoiced'].includes(sp.status) && <button type="button" className="underline" onClick={() => { if (window.confirm('Cancel this sponsorship? Learners will no longer see the sponsor.')) router.put(`/hq/sponsorships/${sp.uuid}`, { action: 'cancel' }, { preserveScroll: true }); }}>Cancel</button>}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {canEdit && s.status === 'active' && <AddSponsorship s={s} talks={talks} competitions={competitions} />}
                    </Card>
                ))}
            </div>
        </HqLayout>
    );
}

function AddSponsorship({ s, talks, competitions }: { s: S; talks: { uuid: string; title: string }[]; competitions: { uuid: string; title: string }[] }) {
    const [f, setF] = useState({ kind: 'talk', ref: '', amount: '', description: '' });
    const list = f.kind === 'talk' ? talks : competitions;
    return (
        <div className="mt-3 grid gap-2 rounded-2xl bg-lumora-canvas p-3 sm:grid-cols-[9rem_1fr_9rem_auto] sm:items-end">
            <Field label="Sponsor a" htmlFor={`k-${s.uuid}`}><Select id={`k-${s.uuid}`} value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value, ref: '' })}><option value="talk">Career Talk</option><option value="competition">Competition</option></Select></Field>
            <Field label="Which one" htmlFor={`r-${s.uuid}`}><Select id={`r-${s.uuid}`} value={f.ref} onChange={(e) => setF({ ...f, ref: e.target.value })}><option value="">Choose…</option>{list.map((x) => <option key={x.uuid} value={x.uuid}>{x.title}</option>)}</Select></Field>
            <Field label="Amount (R, incl. VAT)" htmlFor={`a-${s.uuid}`}><TextInput id={`a-${s.uuid}`} inputMode="decimal" value={f.amount} onChange={(e) => setF({ ...f, amount: e.target.value.replace(/[^\d.]/g, '') })} /></Field>
            <Button disabled={!f.ref || !f.amount} onClick={() => router.post(`/hq/sponsors/${s.uuid}/sponsorships`, f, { preserveScroll: true, onSuccess: () => setF({ kind: 'talk', ref: '', amount: '', description: '' }) })}>Add</Button>
        </div>
    );
}

function Editor({ s, onClose }: { s: S; onClose: () => void }) {
    const [f, setF] = useState({ name: s.name, website: s.website ?? '', contact_name: s.contact_name ?? '', contact_email: s.contact_email ?? '', vat_number: s.vat_number ?? '', address: s.address ?? '', status: s.status });
    const [logo, setLogo] = useState<File | null>(null);
    const save = () => router.post(s.uuid ? `/hq/sponsors/${s.uuid}` : '/hq/sponsors', { ...f, ...(logo ? { logo } : {}) }, { forceFormData: true, preserveScroll: true, onSuccess: onClose });
    return (
        <Card>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Name" htmlFor="sn"><TextInput id="sn" maxLength={160} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} /></Field>
                <Field label="Website" htmlFor="sw"><TextInput id="sw" maxLength={190} value={f.website} onChange={(e) => setF({ ...f, website: e.target.value })} /></Field>
                <Field label="Contact person" htmlFor="sc"><TextInput id="sc" maxLength={120} value={f.contact_name} onChange={(e) => setF({ ...f, contact_name: e.target.value })} /></Field>
                <Field label="Contact email (for invoices)" htmlFor="se"><TextInput id="se" type="email" maxLength={190} value={f.contact_email} onChange={(e) => setF({ ...f, contact_email: e.target.value })} /></Field>
                <Field label="VAT number" htmlFor="sv"><TextInput id="sv" maxLength={20} value={f.vat_number} onChange={(e) => setF({ ...f, vat_number: e.target.value })} /></Field>
                <Field label="Billing address" htmlFor="sa"><TextInput id="sa" maxLength={300} value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} /></Field>
                <Field label="Logo (PNG, JPG or WebP, up to 1 MB)" htmlFor="sl"><input id="sl" type="file" accept=".png,.jpg,.jpeg,.webp" onChange={(e) => setLogo(e.target.files?.[0] ?? null)} /></Field>
                {s.uuid && <Field label="Status" htmlFor="ss"><Select id="ss" value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })}><option value="active">Active</option><option value="inactive">Inactive (hidden from learners)</option></Select></Field>}
            </div>
            <div className="mt-3 flex gap-3"><Button disabled={!f.name} onClick={save}>Save</Button><button type="button" className="text-sm underline" onClick={onClose}>Cancel</button></div>
        </Card>
    );
}
