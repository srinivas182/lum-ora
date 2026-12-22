import { router } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, Select, TextInput } from '../../components/ui';

interface Section { title: string; marks: number; keywords: string[] }
interface Paper { id: number; subject: string; subject_code: string; grade: string; code: string; title: string; minutes: number; total_marks: number; sections: Section[]; active: boolean; sat: number; average: number | null }
interface Props { canEdit: boolean; papers: Paper[]; subjects: { code: string; name: string }[]; week: { started: number; finished: number } }

/**
 * HQ → Exams (Sprint 18B): matric mock outlines modelled on the NSC examination
 * guidelines. Each section has marks and the words that pick CAPS topics; the
 * paper's total is the sum of its sections. Questions come from the content bank.
 */
export default function Exams({ canEdit, papers, subjects, week }: Props) {
    const [editing, setEditing] = useState<Paper | null>(null);
    const blank: Paper = { id: 0, subject: '', subject_code: subjects[0]?.code ?? '', grade: '12', code: 'P1', title: '', minutes: 180, total_marks: 0, sections: [{ title: '', marks: 50, keywords: [] }], active: true, sat: 0, average: null };
    return (
        <HqLayout title="Exams">
            <div className="max-w-6xl space-y-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <p className="max-w-3xl text-sm text-lumora-muted">Matric mock papers for Grade 12. Term tests and timed tests are built automatically from each grade’s CAPS topics. In the last 7 days: {week.started} exams started, {week.finished} handed in.</p>
                    {canEdit && <Button onClick={() => setEditing(blank)}>Add a paper</Button>}
                </div>
                {editing && <Editor paper={editing} subjects={subjects} onClose={() => setEditing(null)} />}
                <Card>
                    <table className="w-full text-left text-sm [&_td]:pr-3 [&_th]:pr-3">
                        <thead><tr className="text-lumora-muted"><th className="py-2">Paper</th><th>Time</th><th>Marks</th><th>Sections</th><th>Written</th><th>Average</th><th /></tr></thead>
                        <tbody>
                            {papers.map((p) => (
                                <tr key={p.id} className="border-t border-lumora-line align-top">
                                    <td className="py-2 font-semibold">{p.title}{!p.active && <span className="ml-2 rounded-full bg-slate-100 px-2 text-xs">Hidden</span>}</td>
                                    <td>{Math.floor(p.minutes / 60)}h{p.minutes % 60 ? ` ${p.minutes % 60}m` : ''}</td>
                                    <td>{p.total_marks}</td>
                                    <td className="text-xs">{p.sections.map((s) => `${s.title} (${s.marks})`).join(' · ')}</td>
                                    <td>{p.sat}</td>
                                    <td>{p.average !== null ? `${p.average}%` : '–'}</td>
                                    <td>{canEdit && <button type="button" className="font-bold underline" onClick={() => setEditing(p)}>Edit</button>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            </div>
        </HqLayout>
    );
}

function Editor({ paper, subjects, onClose }: { paper: Paper; subjects: { code: string; name: string }[]; onClose: () => void }) {
    const [p, setP] = useState(paper);
    const [kw, setKw] = useState(paper.sections.map((s) => s.keywords.join(', ')));
    const total = p.sections.reduce((n, s) => n + (Number(s.marks) || 0), 0);
    const setSection = (i: number, patch: Partial<Section>) => setP({ ...p, sections: p.sections.map((s, j) => (j === i ? { ...s, ...patch } : s)) });
    const save = () => {
        const body = { subject: p.subject_code, code: p.code, title: p.title, minutes: p.minutes, active: p.active, sections: p.sections.map((s, i) => ({ ...s, keywords: (kw[i] ?? '').split(',').map((k) => k.trim()).filter(Boolean) })) };
        if (p.id === 0) router.post('/hq/exams', body, { preserveScroll: true, onSuccess: onClose });
        else router.put(`/hq/exams/${p.id}`, body, { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <Card>
            <h2 className="font-display text-xl font-extrabold">{p.id === 0 ? 'New paper' : p.title}</h2>
            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                {p.id === 0 && <Field label="Subject" htmlFor="es"><Select id="es" value={p.subject_code} onChange={(e) => setP({ ...p, subject_code: e.target.value })}>{subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}</Select></Field>}
                {p.id === 0 && <Field label="Paper" htmlFor="ec"><TextInput id="ec" value={p.code} maxLength={8} onChange={(e) => setP({ ...p, code: e.target.value })} /></Field>}
                <Field label="Title" htmlFor="et"><TextInput id="et" value={p.title} onChange={(e) => setP({ ...p, title: e.target.value })} /></Field>
                <Field label="Minutes" htmlFor="em"><TextInput id="em" inputMode="numeric" value={String(p.minutes)} onChange={(e) => setP({ ...p, minutes: Number(e.target.value.replace(/\D/g, '')) })} /></Field>
            </div>
            <h3 className="mt-4 font-bold">Sections · {total} marks</h3>
            <p className="text-xs text-lumora-muted">Topic words pick CAPS topics whose title contains any of them (for example “calculus, derivative”). With no match, the section draws on all the subject’s topics.</p>
            <div className="mt-2 space-y-2">
                {p.sections.map((s, i) => (
                    <div key={i} className="grid gap-2 sm:grid-cols-[2fr_6rem_3fr_auto]">
                        <TextInput aria-label="Section title" placeholder="Section" value={s.title} onChange={(e) => setSection(i, { title: e.target.value })} />
                        <TextInput aria-label="Marks" inputMode="numeric" value={String(s.marks)} onChange={(e) => setSection(i, { marks: Number(e.target.value.replace(/\D/g, '')) })} />
                        <TextInput aria-label="Topic words" placeholder="topic words, comma-separated" value={kw[i] ?? ''} onChange={(e) => setKw(kw.map((k, j) => (j === i ? e.target.value : k)).concat(i >= kw.length ? [e.target.value] : []))} />
                        <button type="button" className="text-sm underline" onClick={() => { setP({ ...p, sections: p.sections.filter((_, j) => j !== i) }); setKw(kw.filter((_, j) => j !== i)); }}>Remove</button>
                    </div>
                ))}
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-3">
                <Button variant="ghost" onClick={() => { setP({ ...p, sections: [...p.sections, { title: '', marks: 20, keywords: [] }] }); setKw([...kw, '']); }}>Add a section</Button>
                <label className="flex items-center gap-2 text-sm font-bold"><input type="checkbox" checked={p.active} onChange={(e) => setP({ ...p, active: e.target.checked })} /> Learners can write it</label>
                <Button onClick={save}>Save paper</Button>
                <button type="button" className="text-sm underline" onClick={onClose}>Cancel</button>
            </div>
        </Card>
    );
}
