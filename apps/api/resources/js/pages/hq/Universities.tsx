import { router } from '@inertiajs/react';
import { requirementText } from '@lumora/core';
import React, { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

type ApsRules = { subjects: number; life_orientation: string; scale: string; notes: string | null };
interface Institution {
    id: number; slug: string; name: string; short_name: string | null; type: string; province: string | null; website: string | null; active: boolean;
    aps_rules: ApsRules; aps_rules_verified_at: string | null; programmes: number; published: number;
}
interface Req { code: string; name: string; min_level: number }
interface Programme {
    id: number; name: string; faculty: string | null; qualification: string; nqf_level: number | null; min_aps: number | null; aps_maths_lit: number | null; duration_years: number | null;
    source_url: string | null; requirements_year: number | null; requirements: Req[][]; verified_at: string | null; stale: boolean; status: string; notes: string | null; verified_by: string | null; careers: string[];
}
interface Props {
    canEdit: boolean; qualifications: string[]; scales: string[]; loRules: string[]; staleMonths: number; needsChecking: number;
    subjects: { code: string; name: string }[]; careers: { slug: string; name: string }[]; institutions: Institution[]; current: string | null; programmes: Programme[];
}

const Q_LABEL: Record<string, string> = { degree: 'Degree', extended_degree: 'Extended degree', diploma: 'Diploma', higher_certificate: 'Higher Certificate' };
const SCALE_LABEL: Record<string, string> = { levels: 'NSC levels 1–7', levels_with_90: 'Levels, 8 points for 90%+', percent: 'Percentages (e.g. FPS)' };
const LO_LABEL: Record<string, string> = { exclude: 'Life Orientation not counted', include: 'Life Orientation counted', half: 'Life Orientation counts half' };

/** HQ → Universities (Sprint 13A): APS rules, programmes and requirements, verified by a named person, and CSV import. Nothing reaches learners unverified. */
export default function Universities(props: Props) {
    const { institutions, current, programmes, canEdit, needsChecking, staleMonths } = props;
    const inst = institutions.find((i) => i.slug === current) ?? null;
    const [adding, setAdding] = useState(false);
    return (
        <HqLayout title="Universities">
            <div className="max-w-6xl space-y-6">
                <p className="text-lumora-muted">
                    The 26 public universities. Enter or import programmes from each university's prospectus. A programme reaches learners only once someone checks it against the
                    source and marks it verified; any change sends it back to draft. Programmes not checked for {staleMonths} months show learners “check with the university”.
                </p>
                {needsChecking > 0 && <Alert tone="warning">{needsChecking === 1 ? '1 programme needs' : `${needsChecking} programmes need`} checking (never verified, or older than {staleMonths} months).</Alert>}
                <div className="grid gap-6 lg:grid-cols-[18rem_1fr]">
                    <nav aria-label="Universities" className="space-y-1">
                        {institutions.map((i) => (
                            <button key={i.slug} type="button" onClick={() => router.get('/hq/universities', { u: i.slug }, { preserveScroll: true })}
                                className={`flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-sm ${i.slug === current ? 'bg-lumora-charcoal text-white' : 'hover:bg-slate-100'}`}>
                                <span className="font-semibold">{i.short_name} <span className="font-normal opacity-70">· {i.province}</span></span>
                                <span className="text-xs opacity-80">{i.published}/{i.programmes}</span>
                            </button>
                        ))}
                    </nav>
                    <div className="space-y-6">
                        {!inst && <Card><p>Choose a university to see its APS rules and programmes.</p>{canEdit && <ImportCard />}</Card>}
                        {inst && (
                            <>
                                <RulesCard key={inst.slug} inst={inst} props={props} />
                                <div className="flex flex-wrap gap-3">
                                    {canEdit && !adding && <Button onClick={() => setAdding(true)}>Add a programme</Button>}
                                </div>
                                {adding && (
                                    <ProgrammeCard props={props} inst={inst} onDone={() => setAdding(false)} programme={{
                                        id: 0, name: '', faculty: null, qualification: 'degree', nqf_level: 7, min_aps: 30, aps_maths_lit: null, duration_years: 4, source_url: inst.website, requirements_year: new Date().getFullYear() + 1,
                                        requirements: [], verified_at: null, stale: true, status: 'draft', notes: null, verified_by: null, careers: [],
                                    }} />
                                )}
                                {programmes.length === 0 && !adding && <Card><p className="text-lumora-muted">No programmes yet. Add them by hand or import a CSV from the prospectus.</p></Card>}
                                {programmes.map((p) => <ProgrammeCard key={p.id} props={props} inst={inst} programme={p} />)}
                                {canEdit && <ImportCard />}
                            </>
                        )}
                    </div>
                </div>
            </div>
        </HqLayout>
    );
}

function RulesCard({ inst, props }: { inst: Institution; props: Props }) {
    const [rules, setRules] = useState<ApsRules>(inst.aps_rules);
    const [shortName, setShortName] = useState(inst.short_name ?? '');
    const [website, setWebsite] = useState(inst.website ?? '');
    const save = (verified: boolean) => router.put(`/hq/universities/${inst.slug}`, { short_name: shortName, website, active: inst.active, aps_rules: { ...rules }, aps_rules_verified: verified }, { preserveScroll: true });
    return (
        <Card>
            <h2 className="font-display text-xl font-extrabold">{inst.name}</h2>
            <p className="text-sm text-lumora-muted">
                {inst.type === 'university_of_technology' ? 'University of technology' : 'University'} · {inst.province} ·{' '}
                {inst.aps_rules_verified_at ? `APS rules checked ${inst.aps_rules_verified_at}` : 'APS rules not yet checked (default rule)'}
            </p>
            <div className="mt-4 grid gap-3 md:grid-cols-2">
                <Field label="Short name"><TextInput value={shortName} disabled={!props.canEdit} onChange={(e) => setShortName(e.target.value)} /></Field>
                <Field label="Website"><TextInput value={website} disabled={!props.canEdit} onChange={(e) => setWebsite(e.target.value)} /></Field>
                <Field label="Subjects counted for APS">
                    <Select value={rules.subjects} disabled={!props.canEdit} onChange={(e) => setRules({ ...rules, subjects: Number(e.target.value) })}>
                        {[4, 5, 6, 7].map((n) => <option key={n} value={n}>Best {n} subjects (not counting Life Orientation)</option>)}
                    </Select>
                </Field>
                <Field label="Life Orientation">
                    <Select value={rules.life_orientation} disabled={!props.canEdit} onChange={(e) => setRules({ ...rules, life_orientation: e.target.value })}>
                        {props.loRules.map((r) => <option key={r} value={r}>{LO_LABEL[r]}</option>)}
                    </Select>
                </Field>
                <Field label="Points scale">
                    <Select value={rules.scale} disabled={!props.canEdit} onChange={(e) => setRules({ ...rules, scale: e.target.value })}>
                        {props.scales.map((r) => <option key={r} value={r}>{SCALE_LABEL[r]}</option>)}
                    </Select>
                </Field>
                <Field label="Notes (shown with the APS calculator)"><TextInput value={rules.notes ?? ''} disabled={!props.canEdit} maxLength={500} onChange={(e) => setRules({ ...rules, notes: e.target.value })} /></Field>
            </div>
            {props.canEdit && (
                <div className="mt-4 flex flex-wrap gap-3">
                    <Button variant="ghost" onClick={() => save(false)}>Save</Button>
                    <Button onClick={() => save(true)}>Save and mark APS rules checked</Button>
                </div>
            )}
        </Card>
    );
}

interface ReqRow { subject: string; min_level: number; alt_group: string }

function ProgrammeCard({ programme, props, inst, onDone }: { programme: Programme; props: Props; inst: Institution; onDone?: () => void }) {
    const [open, setOpen] = useState(programme.id === 0);
    const [f, setF] = useState(programme);
    const initialRows: ReqRow[] = programme.requirements.flatMap((g, gi) => g.map((o) => ({ subject: o.code, min_level: o.min_level, alt_group: g.length > 1 ? String.fromCharCode(65 + gi) : '' })));
    const [rows, setRows] = useState<ReqRow[]>(initialRows);
    const save = () => {
        const payload = {
            institution_id: inst.id, name: f.name, faculty: f.faculty, qualification: f.qualification, nqf_level: f.nqf_level, min_aps: f.min_aps, aps_maths_lit: f.aps_maths_lit, duration_years: f.duration_years,
            source_url: f.source_url, requirements_year: f.requirements_year, notes: f.notes, careers: f.careers,
            requirements: rows.filter((r) => r.subject).map((r) => ({ subject: r.subject, min_level: r.min_level, alt_group: r.alt_group || null })),
        };
        const opts = { preserveScroll: true, onSuccess: () => onDone?.() };
        if (programme.id) router.put(`/hq/programmes/${programme.id}`, payload, opts);
        else router.post('/hq/programmes', payload, opts);
    };
    const act = (action: 'verify' | 'unpublish') => router.put(`/hq/programmes/${programme.id}/verify`, { action }, { preserveScroll: true });
    const num = (v: string) => (v === '' ? null : Number(v));
    const badge = programme.status === 'published' && !programme.stale ? 'bg-emerald-100 text-emerald-800' : programme.status === 'published' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700';
    return (
        <Card>
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-0 flex-1">
                    <h3 className="font-display text-lg font-extrabold">{programme.name || 'New programme'}</h3>
                    {programme.id > 0 && (
                        <p className="text-sm text-lumora-muted">
                            {Q_LABEL[programme.qualification]} · APS {programme.min_aps ?? '—'}{programme.aps_maths_lit !== null ? ` (Maths Lit ${programme.aps_maths_lit})` : ''} · {programme.requirements_year} ·{' '}
                            {programme.requirements.map((g) => requirementText(g, (n) => `${n}`, ' or ')).join('; ') || 'no subject requirements'}
                        </p>
                    )}
                    {programme.id > 0 && (
                        <p className="mt-1 text-xs">
                            <span className={`rounded-full px-2 py-0.5 font-bold ${badge}`}>{programme.status === 'published' ? (programme.stale ? 'Published · needs re-checking' : 'Published') : 'Draft'}</span>{' '}
                            {programme.verified_at ? `Verified by ${programme.verified_by ?? 'staff'} on ${programme.verified_at}` : 'Not verified'}
                        </p>
                    )}
                </div>
                {programme.id > 0 && <Button variant="ghost" onClick={() => setOpen(!open)}>{open ? 'Close' : props.canEdit ? 'Edit' : 'View'}</Button>}
                {programme.id > 0 && props.canEdit && (programme.status !== 'published' || programme.stale) && <Button onClick={() => act('verify')}>Checked against source · verify</Button>}
                {programme.id > 0 && props.canEdit && programme.status === 'published' && <Button variant="ghost" onClick={() => act('unpublish')}>Unpublish</Button>}
            </div>
            {open && (
                <div className="mt-4 space-y-3">
                    <div className="grid gap-3 md:grid-cols-2">
                        <Field label="Programme name"><TextInput value={f.name} disabled={!props.canEdit} onChange={(e) => setF({ ...f, name: e.target.value })} /></Field>
                        <Field label="Faculty"><TextInput value={f.faculty ?? ''} disabled={!props.canEdit} onChange={(e) => setF({ ...f, faculty: e.target.value || null })} /></Field>
                        <Field label="Qualification">
                            <Select value={f.qualification} disabled={!props.canEdit} onChange={(e) => setF({ ...f, qualification: e.target.value })}>
                                {props.qualifications.map((q) => <option key={q} value={q}>{Q_LABEL[q]}</option>)}
                            </Select>
                        </Field>
                        <Field label="NQF level"><TextInput type="number" value={f.nqf_level ?? ''} disabled={!props.canEdit} onChange={(e) => setF({ ...f, nqf_level: num(e.target.value) })} /></Field>
                        <Field label="Minimum APS"><TextInput type="number" value={f.min_aps ?? ''} disabled={!props.canEdit} onChange={(e) => setF({ ...f, min_aps: num(e.target.value) })} /></Field>
                        <Field label="Minimum APS with Maths Literacy (blank if not accepted)"><TextInput type="number" value={f.aps_maths_lit ?? ''} disabled={!props.canEdit} onChange={(e) => setF({ ...f, aps_maths_lit: num(e.target.value) })} /></Field>
                        <Field label="Duration (years)"><TextInput type="number" value={f.duration_years ?? ''} disabled={!props.canEdit} onChange={(e) => setF({ ...f, duration_years: num(e.target.value) })} /></Field>
                        <Field label="Admission year"><TextInput type="number" value={f.requirements_year ?? ''} disabled={!props.canEdit} onChange={(e) => setF({ ...f, requirements_year: num(e.target.value) })} /></Field>
                        <Field label="Source (prospectus or programme page)"><TextInput value={f.source_url ?? ''} disabled={!props.canEdit} onChange={(e) => setF({ ...f, source_url: e.target.value })} /></Field>
                        <Field label="Notes"><TextInput value={f.notes ?? ''} maxLength={500} disabled={!props.canEdit} onChange={(e) => setF({ ...f, notes: e.target.value || null })} /></Field>
                    </div>
                    <fieldset className="space-y-2">
                        <legend className="font-bold">Subject requirements</legend>
                        <p className="text-xs text-lumora-muted">Give options that can replace each other the same group letter (e.g. Mathematics 5 and Technical Mathematics 5 both in group A).</p>
                        {rows.map((r, i) => (
                            <div key={i} className="flex flex-wrap items-center gap-2">
                                <Select aria-label="Subject" value={r.subject} disabled={!props.canEdit} onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, subject: e.target.value } : x)))}>
                                    <option value="">Choose a subject</option>
                                    {props.subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}
                                </Select>
                                <Select aria-label="Minimum level" value={r.min_level} disabled={!props.canEdit} onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, min_level: Number(e.target.value) } : x)))}>
                                    {[1, 2, 3, 4, 5, 6, 7].map((n) => <option key={n} value={n}>Level {n}</option>)}
                                </Select>
                                <Select aria-label="One-of group" value={r.alt_group} disabled={!props.canEdit} onChange={(e) => setRows(rows.map((x, j) => (j === i ? { ...x, alt_group: e.target.value } : x)))}>
                                    <option value="">Required</option>
                                    {['A', 'B', 'C', 'D'].map((g) => <option key={g} value={g}>One of group {g}</option>)}
                                </Select>
                                {props.canEdit && <Button variant="ghost" onClick={() => setRows(rows.filter((_, j) => j !== i))}>Remove</Button>}
                            </div>
                        ))}
                        {props.canEdit && rows.length < 12 && <Button variant="ghost" onClick={() => setRows([...rows, { subject: '', min_level: 4, alt_group: '' }])}>Add a subject</Button>}
                    </fieldset>
                    <fieldset>
                        <legend className="font-bold">Careers this programme leads to</legend>
                        <div className="mt-2 flex flex-wrap gap-2">
                            {props.careers.map((c) => (
                                <label key={c.slug} className="flex items-center gap-1 rounded-full border px-3 py-1 text-sm">
                                    <input type="checkbox" disabled={!props.canEdit} checked={f.careers.includes(c.slug)}
                                        onChange={(e) => setF({ ...f, careers: e.target.checked ? [...f.careers, c.slug] : f.careers.filter((x) => x !== c.slug) })} /> {c.name}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    {props.canEdit && (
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
            <h3 className="font-display text-lg font-extrabold">Import programmes from CSV</h3>
            <p className="text-sm text-lumora-muted">
                Columns: <code>institution, name, faculty, qualification, nqf_level, min_aps, aps_maths_lit, duration_years, source_url, requirements_year, requirements, careers</code>.
                Requirements look like <code>MATH:5|TECH_MATH:5;PHYS_SCI:5;EN_HL:4|EN_FAL:5</code> (“;” between requirements, “|” for one of). Everything imports as a draft to verify.
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-3">
                <input type="file" accept=".csv,text/csv" aria-label="CSV file" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                <Button disabled={!file} onClick={() => file && router.post('/hq/programmes/import', { file }, { forceFormData: true, preserveScroll: true })}>Import</Button>
            </div>
        </Card>
    );
}
