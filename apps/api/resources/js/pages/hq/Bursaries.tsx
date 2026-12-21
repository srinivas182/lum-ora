import { router } from '@inertiajs/react';
import React, { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, TextInput } from '../../components/ui';

interface Bursary {
    id: number; slug: string | null; name: string; provider: string; description: string | null; requirements: string | null;
    fields: string[]; provinces: string[]; levels: string[]; covers: string[]; opens_on: string | null; closes_on: string | null; rolling: boolean;
    url: string | null; source_url: string | null; notes: string | null; status: string; verified_at: string | null; verified_by: string | null; stale: boolean; saves: number;
}
interface Props {
    canEdit: boolean; show: string; needsChecking: number; staleMonths: number; bursaries: Bursary[];
    options: { fields: string[]; levels: string[]; covers: string[]; provinces: Record<string, string> };
}

const label = (k: string) => k.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase()).replace('It', 'IT').replace('Tvet', 'TVET college');
const BLANK: Bursary = { id: 0, slug: null, name: '', provider: '', description: null, requirements: null, fields: [], provinces: [], levels: ['university'], covers: [], opens_on: null, closes_on: null, rolling: false, url: null, source_url: null, notes: null, status: 'draft', verified_at: null, verified_by: null, stale: true, saves: 0 };

/** HQ → Bursaries (Sprint 15): listings reach learners only once verified by a named person; any change sends them back to draft. */
export default function Bursaries(props: Props) {
    const { bursaries, canEdit, needsChecking, staleMonths, show } = props;
    const [adding, setAdding] = useState(false);
    const tabs = [['all', 'All'], ['draft', 'Drafts'], ['check', 'Needs checking'], ['closed', 'Closed']];
    return (
        <HqLayout title="Bursaries">
            <div className="max-w-5xl space-y-5">
                <p className="text-lumora-muted">
                    Enter or import bursaries from each provider's page. Learners aged 13–18 see a bursary only once someone checks it against the source and marks it verified; any change sends it back
                    to draft. Bursaries not checked for {staleMonths} months show learners “check the provider's page”. Learners who save a bursary get reminders when it opens and 14 and 3 days before it closes.
                </p>
                {needsChecking > 0 && <Alert tone="warning">{needsChecking === 1 ? '1 bursary needs' : `${needsChecking} bursaries need`} checking (never verified, or older than {staleMonths} months).</Alert>}
                <div className="flex flex-wrap gap-2">
                    {tabs.map(([k, l]) => (
                        <button key={k} type="button" onClick={() => router.get('/hq/bursaries', { show: k }, { preserveScroll: true })}
                            className={`rounded-full px-4 py-1 text-sm font-bold ${show === k ? 'bg-lumora-charcoal text-white' : 'bg-slate-100'}`}>{l}</button>
                    ))}
                    {canEdit && !adding && <span className="ml-auto"><Button onClick={() => setAdding(true)}>Add a bursary</Button></span>}
                </div>
                {adding && <BursaryCard bursary={BLANK} props={props} onDone={() => setAdding(false)} />}
                {bursaries.length === 0 && !adding && <Card><p className="text-lumora-muted">No bursaries here yet.</p></Card>}
                {bursaries.map((b) => <BursaryCard key={b.id} bursary={b} props={props} />)}
                {canEdit && <ImportCard />}
            </div>
        </HqLayout>
    );
}

function Chips({ all, value, onChange, disabled, names }: { all: string[]; value: string[]; onChange: (v: string[]) => void; disabled: boolean; names?: Record<string, string> }) {
    return (
        <div className="flex flex-wrap gap-2">
            {all.map((k) => (
                <label key={k} className="flex items-center gap-1 rounded-full border px-3 py-1 text-sm">
                    <input type="checkbox" disabled={disabled} checked={value.includes(k)} onChange={(e) => onChange(e.target.checked ? [...value, k] : value.filter((x) => x !== k))} /> {names?.[k] ?? label(k)}
                </label>
            ))}
        </div>
    );
}

function BursaryCard({ bursary, props, onDone }: { bursary: Bursary; props: Props; onDone?: () => void }) {
    const [open, setOpen] = useState(bursary.id === 0);
    const [f, setF] = useState(bursary);
    const can = props.canEdit;
    const save = () => {
        const payload = { name: f.name, provider: f.provider, description: f.description, requirements: f.requirements, fields: f.fields, provinces: f.provinces, levels: f.levels, covers: f.covers,
            opens_on: f.opens_on, closes_on: f.rolling ? null : f.closes_on, rolling: f.rolling, url: f.url, source_url: f.source_url, notes: f.notes };
        const opts = { preserveScroll: true, onSuccess: () => onDone?.() };
        if (bursary.id) router.put(`/hq/bursaries/${bursary.id}`, payload, opts);
        else router.post('/hq/bursaries', payload, opts);
    };
    const act = (action: 'verify' | 'unpublish') => router.put(`/hq/bursaries/${bursary.id}/verify`, { action }, { preserveScroll: true });
    const published = bursary.status === 'published';
    const badge = published && !bursary.stale ? 'bg-emerald-100 text-emerald-800' : published ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700';
    return (
        <Card>
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-0 flex-1">
                    <h3 className="font-display text-lg font-extrabold">{bursary.name || 'New bursary'}</h3>
                    {bursary.id > 0 && (
                        <>
                            <p className="text-sm text-lumora-muted">
                                {bursary.provider} · {bursary.fields.map(label).join(', ')} · {bursary.provinces.length ? bursary.provinces.join(', ') : 'National'} · {bursary.rolling ? 'Open all year' : `Closes ${bursary.closes_on}`}
                            </p>
                            <p className="mt-1 text-xs">
                                <span className={`rounded-full px-2 py-0.5 font-bold ${badge}`}>{published ? (bursary.stale ? 'Published · needs re-checking' : 'Published') : 'Draft'}</span>{' '}
                                {bursary.verified_at ? `Verified by ${bursary.verified_by ?? 'staff'} on ${bursary.verified_at}` : 'Not verified'} · saved by {bursary.saves} learner{bursary.saves === 1 ? '' : 's'}
                            </p>
                        </>
                    )}
                </div>
                {bursary.id > 0 && <Button variant="ghost" onClick={() => setOpen(!open)}>{open ? 'Close' : can ? 'Edit' : 'View'}</Button>}
                {bursary.id > 0 && can && (!published || bursary.stale) && <Button onClick={() => act('verify')}>Checked against source · verify</Button>}
                {bursary.id > 0 && can && published && <Button variant="ghost" onClick={() => act('unpublish')}>Unpublish</Button>}
            </div>
            {open && (
                <div className="mt-4 space-y-3">
                    <div className="grid gap-3 md:grid-cols-2">
                        <Field label="Bursary name"><TextInput value={f.name} disabled={!can} onChange={(e) => setF({ ...f, name: e.target.value })} /></Field>
                        <Field label="Provider"><TextInput value={f.provider} disabled={!can} onChange={(e) => setF({ ...f, provider: e.target.value })} /></Field>
                        <Field label="Short description (what it pays for, who it's for)"><TextInput value={f.description ?? ''} maxLength={1000} disabled={!can} onChange={(e) => setF({ ...f, description: e.target.value || null })} /></Field>
                        <Field label="Requirements (marks, subjects, citizenship…)"><TextInput value={f.requirements ?? ''} maxLength={2000} disabled={!can} onChange={(e) => setF({ ...f, requirements: e.target.value || null })} /></Field>
                        <Field label="How to apply (link)"><TextInput value={f.url ?? ''} disabled={!can} onChange={(e) => setF({ ...f, url: e.target.value })} /></Field>
                        <Field label="Source (if different)"><TextInput value={f.source_url ?? ''} disabled={!can} onChange={(e) => setF({ ...f, source_url: e.target.value || null })} /></Field>
                        <Field label="Applications open"><TextInput type="date" value={f.opens_on ?? ''} disabled={!can} onChange={(e) => setF({ ...f, opens_on: e.target.value || null })} /></Field>
                        <Field label="Applications close">
                            <TextInput type="date" value={f.closes_on ?? ''} disabled={!can || f.rolling} onChange={(e) => setF({ ...f, closes_on: e.target.value || null })} />
                            <label className="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" disabled={!can} checked={f.rolling} onChange={(e) => setF({ ...f, rolling: e.target.checked })} /> Open all year (no closing date)</label>
                        </Field>
                    </div>
                    <fieldset><legend className="font-bold">Study fields</legend><Chips all={props.options.fields} value={f.fields} disabled={!can} onChange={(v) => setF({ ...f, fields: v })} /></fieldset>
                    <fieldset><legend className="font-bold">Provinces (none = national)</legend><Chips all={Object.keys(props.options.provinces)} names={props.options.provinces} value={f.provinces} disabled={!can} onChange={(v) => setF({ ...f, provinces: v })} /></fieldset>
                    <fieldset><legend className="font-bold">Where you can study</legend><Chips all={props.options.levels} value={f.levels} disabled={!can} onChange={(v) => setF({ ...f, levels: v })} /></fieldset>
                    <fieldset><legend className="font-bold">What it covers</legend><Chips all={props.options.covers} value={f.covers} disabled={!can} onChange={(v) => setF({ ...f, covers: v })} /></fieldset>
                    <Field label="Notes (HQ only)"><TextInput value={f.notes ?? ''} maxLength={500} disabled={!can} onChange={(e) => setF({ ...f, notes: e.target.value || null })} /></Field>
                    {can && (
                        <div className="flex gap-3">
                            <Button onClick={save}>Save as draft</Button>
                            {onDone && <Button variant="ghost" onClick={onDone}>Cancel</Button>}
                        </div>
                    )}
                </div>
            )}
        </Card>
    );
}

function ImportCard() {
    const [file, setFile] = useState<File | null>(null);
    return (
        <Card>
            <h3 className="font-display text-lg font-extrabold">Import bursaries from CSV</h3>
            <p className="text-sm text-lumora-muted">
                Columns: <code>name, provider, description, fields, provinces, levels, covers, opens_on, closes_on, url, source_url, requirements</code>. Lists use “|” (e.g. <code>engineering|mining</code>,
                <code> GP|WC</code>); leave provinces empty for national and closes_on empty for open all year. Everything imports as a draft to verify.
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-3">
                <input type="file" accept=".csv,text/csv" aria-label="CSV file" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                <Button disabled={!file} onClick={() => file && router.post('/hq/bursaries/import', { file }, { forceFormData: true, preserveScroll: true })}>Import</Button>
            </div>
        </Card>
    );
}
