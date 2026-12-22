import { router } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, Select, TextInput } from '../../components/ui';

type T = { en: string; zu?: string };
interface Rubric { key: string; label: T; weight: number }
interface Result { uuid: string; code: string; first_name: string; grade: string; judges: number; score: number | null; spread: boolean; award: string | null; rank: number | null }
interface Comp {
    uuid: string; title: T; brief: T; prize: T; rules: T; rubric: Rubric[]; engine: 'design' | 'code'; artboard: string; age_from: number; age_to: number; grades: string[];
    status: 'draft' | 'live' | 'published'; opens_at: string; closes_at: string; judging_closes_at: string; counts: Record<string, number>; judges: { name: string; email: string }[]; results: Result[];
}

const day = (iso: string) => new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Africa/Johannesburg' });
const local = (iso: string) => new Date(iso).toLocaleString('sv-SE', { timeZone: 'Africa/Johannesburg' }).slice(0, 16).replace(' ', 'T');
const AWARDS: [string, string][] = [['', '—'], ['winner', 'Winner'], ['runner_up', 'Runner-up'], ['third', 'Third'], ['mention', 'Special mention']];

/**
 * HQ → Competitions (Sprint 19C). Set the brief, ages, dates, prize, rules and
 * scoring rubric; add judges by email; after judging, check scores (judges more
 * than 25 points apart are flagged), choose awards and publish.
 */
export default function Competitions({ canEdit, competitions }: { canEdit: boolean; competitions: Comp[] }) {
    const [editing, setEditing] = useState<Comp | null>(null);
    const now = Date.now();
    const blank: Comp = {
        uuid: '', title: { en: '' }, brief: { en: '' }, prize: { en: '' }, rules: { en: 'Your own work only. One entry each. Lumora may show winning entries with first name and grade.' },
        rubric: [{ key: 'idea', label: { en: 'Idea and originality' }, weight: 2 }, { key: 'craft', label: { en: 'Skill and care' }, weight: 2 }, { key: 'clarity', label: { en: 'Clear message' }, weight: 1 }],
        engine: 'design', artboard: 'poster', age_from: 8, age_to: 18, grades: [], status: 'draft',
        opens_at: new Date(now).toISOString(), closes_at: new Date(now + 21 * 864e5).toISOString(), judging_closes_at: new Date(now + 35 * 864e5).toISOString(), counts: {}, judges: [], results: [],
    };
    return (
        <HqLayout title="Competitions">
            <div className="max-w-6xl space-y-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <p className="max-w-3xl text-sm text-lumora-muted">Design and coding competitions for ages 8–18. Learners enter on the canvas or in the code lab; under 13 a parent approves. Each entry is scored by at least two judges who see only a code. Results show first name and grade.</p>
                    {canEdit && <Button onClick={() => setEditing(blank)}>New competition</Button>}
                </div>
                {editing && <Editor c={editing} onClose={() => setEditing(null)} />}
                {competitions.length === 0 && <Card><p>No competitions yet.</p></Card>}
                {competitions.map((c) => <Row key={c.uuid} c={c} canEdit={canEdit} onEdit={() => setEditing(c)} />)}
            </div>
        </HqLayout>
    );
}

function Row({ c, canEdit, onEdit }: { c: Comp; canEdit: boolean; onEdit: () => void }) {
    const [judge, setJudge] = useState({ name: '', email: '' });
    const [awards, setAwards] = useState<Record<string, string>>(Object.fromEntries(c.results.map((r) => [r.uuid, r.award ?? ''])));
    const closed = new Date(c.closes_at).getTime() < Date.now();
    return (
        <Card>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-display text-xl font-extrabold">{c.title.en} <span className="ml-1 rounded-full bg-slate-100 px-2 py-0.5 align-middle text-xs">{c.status}</span></h2>
                    <p className="text-sm text-lumora-muted">{c.engine === 'design' ? `Design · ${c.artboard}` : 'Coding'} · ages {c.age_from}–{c.age_to}{c.grades.length ? ` · grades ${c.grades.join(', ')}` : ''} · {day(c.opens_at)} to {day(c.closes_at)} · judging until {day(c.judging_closes_at)}</p>
                    <p className="mt-1 text-sm">Entries: {c.counts.submitted ?? 0} in{c.counts.awaiting_parent ? `, ${c.counts.awaiting_parent} waiting for a parent` : ''}{c.counts.withdrawn ? `, ${c.counts.withdrawn} withdrawn` : ''} · Prize: {c.prize.en}</p>
                </div>
                {canEdit && c.status !== 'published' && <button type="button" className="font-bold underline" onClick={onEdit}>Edit</button>}
            </div>
            <div className="mt-3 grid gap-4 md:grid-cols-[18rem_1fr]">
                <div>
                    <h3 className="font-bold">Judges ({c.judges.length})</h3>
                    <ul className="text-sm">{c.judges.map((j) => <li key={j.email}>{j.name} · {j.email}</li>)}</ul>
                    {c.judges.length < 2 && <p className="text-xs font-bold text-amber-700">Add at least 2 judges.</p>}
                    {canEdit && c.status !== 'published' && (
                        <div className="mt-2 space-y-2">
                            <TextInput aria-label="Judge name" placeholder="Name" value={judge.name} onChange={(e) => setJudge({ ...judge, name: e.target.value })} />
                            <TextInput aria-label="Judge email" placeholder="Email" type="email" value={judge.email} onChange={(e) => setJudge({ ...judge, email: e.target.value })} />
                            <Button variant="ghost" disabled={!judge.name || !judge.email} onClick={() => router.post(`/hq/competitions/${c.uuid}/judges`, judge, { preserveScroll: true, onSuccess: () => setJudge({ name: '', email: '' }) })}>Add judge</Button>
                        </div>
                    )}
                </div>
                <div>
                    <h3 className="font-bold">Scores</h3>
                    {!closed ? <p className="text-sm text-lumora-muted">Scores appear after entries close.</p> : (
                        <table className="w-full text-left text-sm [&_td]:pr-3 [&_th]:pr-3">
                            <thead><tr className="text-lumora-muted"><th className="py-1">#</th><th>Entry</th><th>Learner</th><th>Judges</th><th>Score</th><th>Award</th></tr></thead>
                            <tbody>
                                {c.results.map((r) => (
                                    <tr key={r.uuid} className="border-t border-lumora-line">
                                        <td className="py-1">{r.rank ?? '–'}</td><td>{r.code}</td><td>{r.first_name}{r.grade ? `, Gr ${r.grade}` : ''}</td><td>{r.judges}</td>
                                        <td>{r.score ?? '–'}{r.spread && <span className="ml-1 rounded-full bg-amber-100 px-2 text-xs font-bold text-amber-800" title="Judges are more than 25 points apart">check</span>}</td>
                                        <td>{c.status === 'published' ? (AWARDS.find(([k]) => k === (r.award ?? ''))?.[1] ?? '—') : (
                                            <Select aria-label={`Award for ${r.code}`} value={awards[r.uuid] ?? ''} onChange={(e) => setAwards({ ...awards, [r.uuid]: e.target.value })}>{AWARDS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
                                        )}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    {canEdit && closed && c.status !== 'published' && c.results.length > 0 && (
                        <Button className="mt-3" onClick={() => { if (window.confirm('Publish results and tell every entrant and parent?')) router.post(`/hq/competitions/${c.uuid}/publish`, { awards: Object.fromEntries(Object.entries(awards).filter(([, v]) => v)) }, { preserveScroll: true }); }}>Publish results</Button>
                    )}
                </div>
            </div>
        </Card>
    );
}

function Editor({ c, onClose }: { c: Comp; onClose: () => void }) {
    const [f, setF] = useState({ ...c, opens_at: local(c.opens_at), closes_at: local(c.closes_at), judging_closes_at: local(c.judging_closes_at), gradesText: c.grades.join(', ') });
    const text = (k: 'title' | 'brief' | 'prize' | 'rules', lang: 'en' | 'zu', v: string) => setF({ ...f, [k]: { ...f[k], [lang]: v } });
    const tz = (v: string) => `${v}:00+02:00`;
    const save = (status: 'draft' | 'live') => {
        const body = {
            title: f.title, brief: f.brief, prize: f.prize, rules: f.rules, engine: f.engine, artboard: f.artboard, age_from: f.age_from, age_to: f.age_to,
            grades: f.gradesText.split(',').map((g) => g.trim()).filter(Boolean), opens_at: tz(f.opens_at), closes_at: tz(f.closes_at), judging_closes_at: tz(f.judging_closes_at), rubric: f.rubric, status,
        };
        if (!c.uuid) router.post('/hq/competitions', body as never, { preserveScroll: true, onSuccess: onClose });
        else router.put(`/hq/competitions/${c.uuid}`, body as never, { preserveScroll: true, onSuccess: onClose });
    };
    const area = 'block w-full rounded-xl border border-lumora-line p-2 text-sm';
    return (
        <Card>
            <h2 className="font-display text-xl font-extrabold">{c.uuid ? c.title.en : 'New competition'}</h2>
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                <Field label="Title" htmlFor="ct"><TextInput id="ct" maxLength={80} value={f.title.en} onChange={(e) => text('title', 'en', e.target.value)} /></Field>
                <Field label="Title in isiZulu (optional)" htmlFor="ctz"><TextInput id="ctz" maxLength={80} value={f.title.zu ?? ''} onChange={(e) => text('title', 'zu', e.target.value)} /></Field>
                <Field label="Brief" htmlFor="cb"><textarea id="cb" rows={3} maxLength={800} className={area} value={f.brief.en} onChange={(e) => text('brief', 'en', e.target.value)} /></Field>
                <Field label="Brief in isiZulu (optional)" htmlFor="cbz"><textarea id="cbz" rows={3} maxLength={800} className={area} value={f.brief.zu ?? ''} onChange={(e) => text('brief', 'zu', e.target.value)} /></Field>
                <Field label="Prize" htmlFor="cp"><TextInput id="cp" maxLength={200} value={f.prize.en} onChange={(e) => text('prize', 'en', e.target.value)} /></Field>
                <Field label="Rules" htmlFor="cr"><textarea id="cr" rows={2} maxLength={1500} className={area} value={f.rules.en} onChange={(e) => text('rules', 'en', e.target.value)} /></Field>
            </div>
            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                <Field label="Kind" htmlFor="ce"><Select id="ce" value={f.engine} disabled={!!c.uuid} onChange={(e) => setF({ ...f, engine: e.target.value as 'design' | 'code' })}><option value="design">Design</option><option value="code">Coding</option></Select></Field>
                {f.engine === 'design' && <Field label="Canvas" htmlFor="ca"><Select id="ca" value={f.artboard} onChange={(e) => setF({ ...f, artboard: e.target.value })}><option value="poster">Poster</option><option value="phone">Phone screen</option><option value="logo">Logo</option></Select></Field>}
                <Field label="Ages from" htmlFor="cf"><TextInput id="cf" inputMode="numeric" value={String(f.age_from)} onChange={(e) => setF({ ...f, age_from: Number(e.target.value.replace(/\D/g, '')) })} /></Field>
                <Field label="Ages to" htmlFor="cto"><TextInput id="cto" inputMode="numeric" value={String(f.age_to)} onChange={(e) => setF({ ...f, age_to: Number(e.target.value.replace(/\D/g, '')) })} /></Field>
                <Field label="Grades (optional)" htmlFor="cg"><TextInput id="cg" placeholder="e.g. 8, 9" value={f.gradesText} onChange={(e) => setF({ ...f, gradesText: e.target.value })} /></Field>
                <Field label="Opens" htmlFor="co"><TextInput id="co" type="datetime-local" value={f.opens_at} onChange={(e) => setF({ ...f, opens_at: e.target.value })} /></Field>
                <Field label="Closes" htmlFor="cc"><TextInput id="cc" type="datetime-local" value={f.closes_at} onChange={(e) => setF({ ...f, closes_at: e.target.value })} /></Field>
                <Field label="Judging ends" htmlFor="cj"><TextInput id="cj" type="datetime-local" value={f.judging_closes_at} onChange={(e) => setF({ ...f, judging_closes_at: e.target.value })} /></Field>
            </div>
            <h3 className="mt-4 font-bold">How judges score (1–5 each)</h3>
            <div className="mt-2 space-y-2">
                {f.rubric.map((r, i) => (
                    <div key={i} className="grid gap-2 sm:grid-cols-[8rem_1fr_7rem_auto]">
                        <TextInput aria-label="Key" value={r.key} onChange={(e) => setF({ ...f, rubric: f.rubric.map((x, j) => (j === i ? { ...x, key: e.target.value.replace(/[^a-z0-9_-]/gi, '').toLowerCase() } : x)) })} />
                        <TextInput aria-label="Criterion" value={r.label.en} onChange={(e) => setF({ ...f, rubric: f.rubric.map((x, j) => (j === i ? { ...x, label: { ...x.label, en: e.target.value } } : x)) })} />
                        <Select aria-label="Weight" value={String(r.weight)} onChange={(e) => setF({ ...f, rubric: f.rubric.map((x, j) => (j === i ? { ...x, weight: Number(e.target.value) } : x)) })}>{[1, 2, 3, 4, 5].map((n) => <option key={n} value={n}>×{n}</option>)}</Select>
                        <button type="button" className="text-sm underline" disabled={f.rubric.length <= 2} onClick={() => setF({ ...f, rubric: f.rubric.filter((_, j) => j !== i) })}>Remove</button>
                    </div>
                ))}
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-3">
                {f.rubric.length < 6 && <Button variant="ghost" onClick={() => setF({ ...f, rubric: [...f.rubric, { key: `c${f.rubric.length + 1}`, label: { en: '' }, weight: 1 }] })}>Add a criterion</Button>}
                <Button variant="ghost" onClick={() => save('draft')}>Save as draft</Button>
                <Button onClick={() => save('live')}>Save and go live</Button>
                <button type="button" className="text-sm underline" onClick={onClose}>Cancel</button>
            </div>
        </Card>
    );
}
