import { router } from '@inertiajs/react';
import React, { useMemo, useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, TextInput } from '../../components/ui';

type Text = { en: string; zu: string };
interface Area { id: number; key: string; icon: string; colour: string; active: boolean; name: Text; description: Text; explore: Text }
interface SubjectRow { id: number; code: string; name: string; weights: Record<number, number> }
interface Props { canEdit: boolean; areas: Area[]; subjects: SubjectRow[]; evidence: { learners: number; pieces: number } }

/** HQ → Strengths (Sprint 7A): the six areas and the subject map. */
export default function Strengths({ canEdit, areas, subjects, evidence }: Props) {
    const [filter, setFilter] = useState('');
    const shown = useMemo(() => subjects.filter((s) => s.name.toLowerCase().includes(filter.toLowerCase())), [subjects, filter]);
    return (
        <HqLayout title="Strengths">
            <div className="max-w-6xl space-y-6">
                <p className="text-lumora-muted">
                    The six Strength Map areas, in English and isiZulu. These are working names until Lumora's wording is agreed.
                    {' '}{evidence.pieces} pieces of evidence for {evidence.learners} learners so far. Evidence weights are in Settings.
                </p>
                <div className="grid gap-4 md:grid-cols-2">
                    {areas.map((a) => <AreaCard key={a.id} area={a} canEdit={canEdit} />)}
                </div>
                <Card>
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="font-display text-xl font-extrabold">Subjects → areas</h2>
                            <p className="text-sm text-lumora-muted">When a topic becomes confident or mastered, its subject adds ability evidence to these areas. Weight 0–1; empty means none.</p>
                        </div>
                        <Labelled label="Find a subject" value={filter} onChange={(e) => setFilter(e.target.value)} />
                    </div>
                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-lumora-muted">
                                    <th className="py-2 pr-3">Subject</th>
                                    {areas.map((a) => <th key={a.id} className="px-1 py-2" title={a.name.en}>{a.icon}</th>)}
                                    <th />
                                </tr>
                            </thead>
                            <tbody>{shown.map((s) => <SubjectLine key={s.id} subject={s} areas={areas} canEdit={canEdit} />)}</tbody>
                        </table>
                    </div>
                </Card>
            </div>
        </HqLayout>
    );
}

function AreaCard({ area, canEdit }: { area: Area; canEdit: boolean }) {
    const [form, setForm] = useState(area);
    const set = (field: 'name' | 'description' | 'explore', lang: 'en' | 'zu', v: string) => setForm({ ...form, [field]: { ...form[field], [lang]: v } });
    return (
        <Card>
            <div className="flex items-center gap-3">
                <span aria-hidden className="grid h-10 w-10 place-items-center rounded-xl text-xl" style={{ backgroundColor: `${form.colour}22` }}>{form.icon}</span>
                <h2 className="font-display text-lg font-extrabold">{form.name.en}</h2>
                <label className="ml-auto flex items-center gap-2 text-sm font-bold">
                    <input type="checkbox" checked={form.active} disabled={!canEdit} onChange={(e) => setForm({ ...form, active: e.target.checked })} /> Shown
                </label>
            </div>
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                {(['en', 'zu'] as const).map((lang) => (
                    <div key={lang} className="space-y-2">
                        <Labelled label={lang === 'en' ? 'Name (English)' : 'Name (isiZulu)'} value={form.name[lang]} disabled={!canEdit} onChange={(e) => set('name', lang, e.target.value)} />
                        <Labelled label="One line" value={form.description[lang]} disabled={!canEdit} onChange={(e) => set('description', lang, e.target.value)} />
                        <Labelled label="Things to try" value={form.explore[lang]} disabled={!canEdit} onChange={(e) => set('explore', lang, e.target.value)} />
                    </div>
                ))}
            </div>
            {canEdit && <Button className="mt-3" onClick={() => router.put(`/hq/strengths/areas/${area.id}`, { ...form }, { preserveScroll: true })}>Save</Button>}
        </Card>
    );
}

function SubjectLine({ subject, areas, canEdit }: { subject: SubjectRow; areas: Area[]; canEdit: boolean }) {
    const [weights, setWeights] = useState<Record<number, string>>(() => Object.fromEntries(areas.map((a) => [a.id, subject.weights[a.id] ? String(subject.weights[a.id]) : ''])));
    return (
        <tr className="border-t border-lumora-line">
            <td className="py-2 pr-3 font-bold">{subject.name}</td>
            {areas.map((a) => (
                <td key={a.id} className="px-1 py-1">
                    <input aria-label={`${subject.name}: ${a.name.en}`} inputMode="decimal" disabled={!canEdit} value={weights[a.id]} onChange={(e) => setWeights({ ...weights, [a.id]: e.target.value })}
                        className="w-14 rounded-lg border border-lumora-line px-2 py-1 text-center" />
                </td>
            ))}
            <td className="py-1 pl-2">
                {canEdit && <Button variant="ghost" onClick={() => router.put(`/hq/strengths/subjects/${subject.id}`, { weights: Object.fromEntries(Object.entries(weights).map(([k, v]) => [k, v === '' ? null : Number(v)])) }, { preserveScroll: true })}>Save</Button>}
            </td>
        </tr>
    );
}

function Labelled({ label, ...rest }: React.InputHTMLAttributes<HTMLInputElement> & { label: string }) {
    return <Field label={label}><TextInput aria-label={label} {...rest} /></Field>;
}
