import { Link, router, useForm } from '@inertiajs/react';
import { checkLab, LAB_MODELS, partAt, placeAt, removeAt, runLab, runTests, toolsFor, type AllowedPart, type LabModel, type LabScene, type LabTest, type Material, type PartKind, type Placement, type Scene, type TestSpec, type Tool, blankVenture, checkVenture, VENTURE_SECTIONS, ventureVars, type VenturePlan, type VentureScene, type VentureSection, type VentureTest } from '@lumora/core';
import { useMemo, useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';
import View2D from '../../components/workbench/View2D';
import { tr } from '../../lib/i18n';

type T = { en: string; zu: string };
type Check = { key: string; kind?: string; min?: number; min_words?: number; load?: number; height?: number; parts?: number; budget?: number } | null;
type Step = { text: T; hint: T; check: Check };
interface ChallengeBody { title: T; brief: T; minutes: number; status: string; scene: Scene & { depth?: number }; parts: AllowedPart[]; tests: TestSpec[]; steps: Step[]; start: Placement[]; solution: Placement[]; model_ids: string[] }
interface Level { id: number; number: number; name: T; challenges: { uuid: string; engine: string; title: string; status: string; version: number; source: string; learners: number; passed: number; tests: number }[] }
interface SkillRow { id: number; key: string; name: T; description: T; icon: string; colour: string; areas: Record<string, number>; age_from: number; age_to: number; status: string; levels: Level[] }
interface Model { uuid: string; name: string; bytes: number; licence: string; source_url: string | null; attribution: string | null; status: string; has_proof: boolean; url: string; approved_by: string | null }
interface Props {
    canEdit: boolean; areas: { key: string; icon: string; name: string }[]; skills: SkillRow[];
    selected: (Omit<ChallengeBody, 'solution' | 'scene' | 'tests'> & { uuid: string; engine: string; level_id: number; version: number; source: string; scene: Record<string, unknown>; tests: Record<string, unknown>[]; solution: unknown }) | null; models: Model[];
}

const KINDS: PartKind[] = ['pier', 'beam', 'block', 'brace'];
const MATERIALS: Material[] = ['wood', 'steel', 'concrete', 'stone'];
const tone = (s: string) => (s === 'published' || s === 'approved' ? 'bg-emerald-100 text-emerald-800' : s === 'withdrawn' ? 'bg-slate-200 text-slate-700' : 'bg-amber-100 text-amber-800');
const blankChallenge = (): ChallengeBody => ({
    title: { en: '', zu: '' }, brief: { en: '', zu: '' }, minutes: 8, status: 'draft',
    scene: { width: 10, height: 6, depth: 3, ground: [3, 3, 0, 0, 0, 0, 0, 0, 3, 3], road: 3 },
    parts: [{ kind: 'pier', materials: ['wood'], lengths: [1, 2, 3, 4] }, { kind: 'beam', materials: ['wood', 'steel'], lengths: [1, 2, 3, 4], depths: [1] }],
    tests: [{ key: 'reach' }, { key: 'load', load: 10 }],
    steps: [{ text: { en: '', zu: '' }, hint: { en: '', zu: '' }, check: { key: 'reach' } }],
    start: [], solution: [], model_ids: [],
});

/** HQ → Skills (Sprint 9D): the no-code Skill Builder and licensed 3D models. */
export default function Skills({ canEdit, areas, skills, selected, models }: Props) {
    const [mode, setMode] = useState<{ type: 'skill'; skill: SkillRow | null } | { type: 'challenge'; levelId: number; engine: string } | null>(selected ? { type: 'challenge', levelId: selected.level_id, engine: selected.engine } : null);
    return (
        <HqLayout title="Skills">
            <div className="max-w-7xl space-y-5">
                <p className="text-sm text-lumora-muted">
                    Skills, levels and build challenges for the Workbench, made without code. A challenge can only be published when its reference solution passes its own tests on the server.
                    Changing a published challenge's scene, parts or tests starts learners afresh on it.
                </p>
                <div className="grid gap-5 lg:grid-cols-[22rem_minmax(0,1fr)]">
                    <div className="space-y-3">
                        {canEdit && <Button variant="ghost" onClick={() => { router.get('/hq/skills', {}, { preserveScroll: true, preserveState: true }); setMode({ type: 'skill', skill: null }); }}>New skill</Button>}
                        {skills.map((s) => (
                            <Card key={s.id} className="space-y-2">
                                <div className="flex items-center gap-2">
                                    <span className="text-2xl" aria-hidden>{s.icon}</span>
                                    <div className="flex-1"><p className="font-bold">{s.name.en}</p><p className="text-xs text-lumora-muted">Ages {s.age_from}–{s.age_to} · {s.key}</p></div>
                                    <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${tone(s.status)}`}>{s.status}</span>
                                </div>
                                {canEdit && <button type="button" className="text-sm font-bold underline" onClick={() => setMode({ type: 'skill', skill: s })}>Edit skill</button>}
                                {s.levels.map((l) => (
                                    <div key={l.id} className="space-y-1 rounded-xl bg-lumora-canvas p-2">
                                        <LevelName skillId={s.id} level={l} canEdit={canEdit} />
                                        <ul className="space-y-1">
                                            {l.challenges.map((c) => (
                                                <li key={c.uuid}>
                                                    <Link href={`/hq/skills?challenge=${c.uuid}`} preserveScroll onClick={() => setMode({ type: 'challenge', levelId: l.id, engine: c.engine })}
                                                        className={`block rounded-lg px-2 py-1 text-sm hover:bg-white ${selected?.uuid === c.uuid ? 'bg-white font-bold' : ''}`}>
                                                        <span className="flex items-center justify-between gap-2"><span>{c.engine === 'lab' ? '🔬 ' : c.engine === 'make' ? '🎨 ' : c.engine === 'venture' ? '💡 ' : c.engine === 'code' ? '💻 ' : c.engine === 'design' ? '🖌️ ' : '🏗️ '}{c.title}</span><span className={`rounded-full px-2 text-[11px] font-bold ${tone(c.status)}`}>{c.status}</span></span>
                                                        <span className="text-[11px] text-lumora-muted">v{c.version} · {c.source === 'hq' ? 'edited in HQ' : 'built-in'} · {c.passed}/{c.learners} passed · {c.tests} tests per try</span>
                                                    </Link>
                                                </li>
                                            ))}
                                        </ul>
                                        {canEdit && <span className="flex gap-3">
                                            <button type="button" className="text-xs font-bold underline" onClick={() => { router.get('/hq/skills', {}, { preserveScroll: true, preserveState: true }); setMode({ type: 'challenge', levelId: l.id, engine: 'build' }); }}>New build challenge</button>
                                            <button type="button" className="text-xs font-bold underline" onClick={() => { router.get('/hq/skills', {}, { preserveScroll: true, preserveState: true }); setMode({ type: 'challenge', levelId: l.id, engine: 'lab' }); }}>New lab</button>
                                            <button type="button" className="text-xs font-bold underline" onClick={() => { router.get('/hq/skills', {}, { preserveScroll: true, preserveState: true }); setMode({ type: 'challenge', levelId: l.id, engine: 'make' }); }}>New make</button>
                                            <button type="button" className="text-xs font-bold underline" onClick={() => { router.get('/hq/skills', {}, { preserveScroll: true, preserveState: true }); setMode({ type: 'challenge', levelId: l.id, engine: 'venture' }); }}>New venture</button>
                                        </span>}
                                    </div>
                                ))}
                                {canEdit && <NewLevel skillId={s.id} />}
                            </Card>
                        ))}
                    </div>
                    <div>
                        {mode?.type === 'skill' && <SkillForm key={mode.skill?.id ?? 'new'} skill={mode.skill} areas={areas} />}
                        {mode?.type === 'challenge' && (selected?.engine ?? mode.engine) === 'lab' && <LabEditor key={selected?.uuid ?? `new-lab-${mode.levelId}`} levelId={mode.levelId} initial={selected} canEdit={canEdit} />}
                        {mode?.type === 'challenge' && (selected?.engine ?? mode.engine) === 'make' && <MakeEditor key={selected?.uuid ?? `new-make-${mode.levelId}`} levelId={mode.levelId} initial={selected} canEdit={canEdit} />}
                        {mode?.type === 'challenge' && (selected?.engine ?? mode.engine) === 'venture' && <VentureEditor key={selected?.uuid ?? `new-venture-${mode.levelId}`} levelId={mode.levelId} initial={selected} canEdit={canEdit} />}
                        {mode?.type === 'challenge' && !['lab', 'make', 'venture'].includes(selected?.engine ?? mode.engine) && <ChallengeEditor key={selected?.uuid ?? `new-${mode.levelId}`} levelId={mode.levelId} initial={selected as never} canEdit={canEdit} models={models.filter((m) => m.status === 'approved')} />}
                        {!mode && <Card><p className="text-sm text-lumora-muted">Choose a challenge to edit, or create a skill.</p></Card>}
                    </div>
                </div>
                <Models models={models} canEdit={canEdit} />
            </div>
        </HqLayout>
    );
}

function Pair({ label, value, onChange, long = false, disabled = false }: { label: string; value: T; onChange: (v: T) => void; long?: boolean; disabled?: boolean }) {
    const Input = long ? 'textarea' : 'input';
    return (
        <div className="grid gap-2 md:grid-cols-2">
            {(['en', 'zu'] as const).map((l) => (
                <Field key={l} label={`${label} (${l === 'en' ? 'English' : 'isiZulu'})`} htmlFor={`${label}-${l}`}>
                    <Input id={`${label}-${l}`} disabled={disabled} rows={long ? 2 : undefined} value={value[l]} onChange={(e: { target: { value: string } }) => onChange({ ...value, [l]: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </Field>
            ))}
        </div>
    );
}

function LevelName({ skillId, level, canEdit }: { skillId: number; level: Level; canEdit: boolean }) {
    const [editing, setEditing] = useState(false);
    const [name, setName] = useState(level.name);
    if (!editing) return <p className="flex items-center justify-between text-sm font-bold">Level {level.number}: {level.name.en}{canEdit && <button type="button" className="text-xs underline" onClick={() => setEditing(true)}>Rename</button>}</p>;
    return (
        <div className="space-y-1">
            <Pair label="Level name" value={name} onChange={setName} />
            <Button onClick={() => router.post(`/hq/skills/${skillId}/levels`, { id: level.id, name }, { preserveScroll: true, onSuccess: () => setEditing(false) })}>Save</Button>
        </div>
    );
}

function NewLevel({ skillId }: { skillId: number }) {
    const [name, setName] = useState<T | null>(null);
    if (!name) return <button type="button" className="text-sm font-bold underline" onClick={() => setName({ en: '', zu: '' })}>New level</button>;
    return (
        <div className="space-y-1">
            <Pair label="New level" value={name} onChange={setName} />
            <Button onClick={() => router.post(`/hq/skills/${skillId}/levels`, { name }, { preserveScroll: true, onSuccess: () => setName(null) })}>Add level</Button>
        </div>
    );
}

function SkillForm({ skill, areas }: { skill: SkillRow | null; areas: Props['areas'] }) {
    const form = useForm({
        key: skill?.key ?? '', name: skill?.name ?? { en: '', zu: '' }, description: skill?.description ?? { en: '', zu: '' }, icon: skill?.icon ?? '🛠️', colour: skill?.colour ?? '#F4B740',
        areas: skill?.areas ?? { making: 1 } as Record<string, number>, age_from: skill?.age_from ?? 8, age_to: skill?.age_to ?? 18, status: skill?.status ?? 'draft',
    });
    const submit = () => (skill ? form.put(`/hq/skills/${skill.id}`, { preserveScroll: true }) : form.post('/hq/skills', { preserveScroll: true }));
    return (
        <Card className="space-y-3">
            <h2 className="font-display text-xl font-extrabold">{skill ? `Edit ${skill.name.en}` : 'New skill'}</h2>
            {Object.keys(form.errors).length > 0 && <Alert tone="error">{Object.values(form.errors)[0]}</Alert>}
            <div className="flex flex-wrap gap-2">
                <Field label="Key" htmlFor="sk-key"><TextInput id="sk-key" value={form.data.key} onChange={(e) => form.setData('key', e.target.value)} placeholder="science_nature" /></Field>
                <Field label="Icon" htmlFor="sk-icon"><TextInput id="sk-icon" value={form.data.icon} onChange={(e) => form.setData('icon', e.target.value)} className="w-20" /></Field>
                <Field label="Colour" htmlFor="sk-col"><TextInput id="sk-col" value={form.data.colour} onChange={(e) => form.setData('colour', e.target.value)} className="w-28" /></Field>
                <Field label="Ages from" htmlFor="sk-af"><TextInput id="sk-af" type="number" value={form.data.age_from} onChange={(e) => form.setData('age_from', Number(e.target.value))} className="w-20" /></Field>
                <Field label="to" htmlFor="sk-at"><TextInput id="sk-at" type="number" value={form.data.age_to} onChange={(e) => form.setData('age_to', Number(e.target.value))} className="w-20" /></Field>
                <Field label="Status" htmlFor="sk-st"><Select id="sk-st" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}><option>draft</option><option>published</option><option>withdrawn</option></Select></Field>
            </div>
            <Pair label="Name" value={form.data.name} onChange={(v) => form.setData('name', v)} />
            <Pair label="Description" value={form.data.description} onChange={(v) => form.setData('description', v)} long />
            <div>
                <p className="mb-1 text-sm font-bold">Strength areas a passed challenge adds to (0–1)</p>
                <div className="grid grid-cols-2 gap-2 md:grid-cols-3">
                    {areas.map((a) => (
                        <label key={a.key} className="flex items-center gap-2 text-sm"><span className="w-28">{a.icon} {a.name}</span>
                            <input type="number" min={0} max={1} step={0.1} value={form.data.areas[a.key] ?? 0} className="w-20 rounded-lg border px-2 py-1" onChange={(e) => form.setData('areas', { ...form.data.areas, [a.key]: Number(e.target.value) })} />
                        </label>
                    ))}
                </div>
            </div>
            <Button onClick={submit} disabled={form.processing}>Save skill</Button>
        </Card>
    );
}

function ChallengeEditor({ levelId, initial, canEdit, models }: { levelId: number; initial: (ChallengeBody & { uuid: string; version: number }) | null; canEdit: boolean; models: Model[] }) {
    const [b, setB] = useState<ChallengeBody>(() => (initial ? { ...initial, steps: initial.steps.map((s) => ({ ...s, hint: s.hint ?? { en: '', zu: '' } })) } : blankChallenge()));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [target, setTarget] = useState<'solution' | 'start'>('solution');
    const tools = useMemo(() => toolsFor(b.parts), [b.parts]);
    const [tool, setTool] = useState<Tool | null>(tools[0] ?? null);
    const [removing, setRemoving] = useState(false);
    const solutionResult = useMemo(() => runTests(b.scene, b.solution, b.tests, b.parts), [b]);
    const scene = b.scene;
    const set = (patch: Partial<ChallengeBody>) => setB({ ...b, ...patch });
    const setScene = (patch: Partial<ChallengeBody['scene']>) => {
        const next = { ...scene, ...patch };
        if (patch.width !== undefined) next.ground = Array.from({ length: patch.width }, (_, i) => scene.ground[i] ?? 0);
        set({ scene: next });
    };
    const design = b[target];
    const onCell = (x: number, y: number) => {
        if (!canEdit) return;
        if (removing || (partAt(design, x, y) >= 0 && !tool)) { set({ [target]: removeAt(design, x, y) } as Partial<ChallengeBody>); return; }
        if (!tool) return;
        const next = placeAt(scene, design, tool, x, y);
        if (next) set({ [target]: next } as Partial<ChallengeBody>);
    };
    const testOf = (key: TestSpec['key']) => b.tests.find((x) => x.key === key) as (TestSpec & Record<string, number>) | undefined;
    const setTest = (key: TestSpec['key'], value: Record<string, number> | null) => {
        const others = b.tests.filter((x) => x.key !== key);
        set({ tests: value === null ? others : [...others, { key, ...value } as TestSpec] });
    };
    const save = () => router.visit(initial ? `/hq/skills/challenges/${initial.uuid}` : '/hq/skills/challenges', {
        method: initial ? 'put' : 'post', data: { level_id: levelId, challenge: b } as never, preserveScroll: true,
        onError: (e) => setErrors(e as Record<string, string>),
    });
    const ro = !canEdit;
    return (
        <Card className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-display text-xl font-extrabold">{initial ? `${initial.title.en} · v${initial.version}` : 'New challenge'}</h2>
                {canEdit && <div className="flex items-center gap-2">
                    <Select aria-label="Status" value={b.status} onChange={(e) => set({ status: e.target.value })}><option>draft</option><option>published</option><option>withdrawn</option></Select>
                    <Button onClick={save} disabled={b.status === 'published' && !solutionResult.passed}>Save</Button>
                </div>}
            </div>
            {b.status === 'published' && !solutionResult.passed && <Alert tone="warning">The reference solution must pass every test before this can be published.</Alert>}
            {Object.keys(errors).length > 0 && <Alert tone="error">{Object.entries(errors)[0]!.join(': ')}</Alert>}

            <section className="space-y-2">
                <h3 className="font-bold">Basics</h3>
                <Pair label="Title" value={b.title} onChange={(v) => set({ title: v })} disabled={ro} />
                <Pair label="Brief (read aloud)" value={b.brief} onChange={(v) => set({ brief: v })} long disabled={ro} />
                <Field label="Minutes" htmlFor="ch-min"><TextInput id="ch-min" type="number" value={b.minutes} disabled={ro} onChange={(e) => set({ minutes: Number(e.target.value) })} className="w-24" /></Field>
            </section>

            <section className="space-y-2">
                <h3 className="font-bold">Scene</h3>
                <div className="flex flex-wrap gap-2">
                    <Field label="Width" htmlFor="sc-w"><TextInput id="sc-w" type="number" min={4} max={16} value={scene.width} disabled={ro} onChange={(e) => setScene({ width: Math.max(4, Math.min(16, Number(e.target.value))) })} className="w-20" /></Field>
                    <Field label="Height" htmlFor="sc-h"><TextInput id="sc-h" type="number" min={3} max={10} value={scene.height} disabled={ro} onChange={(e) => setScene({ height: Math.max(3, Math.min(10, Number(e.target.value))) })} className="w-20" /></Field>
                    <Field label="Depth (3D)" htmlFor="sc-d"><TextInput id="sc-d" type="number" min={1} max={4} value={scene.depth ?? 3} disabled={ro} onChange={(e) => setScene({ depth: Number(e.target.value) })} className="w-20" /></Field>
                    <Field label="Road height (bridges)" htmlFor="sc-r"><TextInput id="sc-r" type="number" min={0} value={scene.road ?? ''} disabled={ro} onChange={(e) => setScene({ road: e.target.value === '' ? undefined : Number(e.target.value) })} className="w-24" /></Field>
                </div>
                <div>
                    <p className="text-sm font-bold">Ground height per column</p>
                    <div className="flex flex-wrap gap-1">
                        {scene.ground.map((g, i) => <input key={i} aria-label={`Ground column ${i + 1}`} type="number" min={0} max={scene.height - 1} value={g} disabled={ro} className="w-12 rounded border px-1 text-center"
                            onChange={(e) => setScene({ ground: scene.ground.map((x, k) => (k === i ? Math.max(0, Math.min(scene.height - 1, Number(e.target.value))) : x)) })} />)}
                    </div>
                </div>
            </section>

            <section className="space-y-2">
                <h3 className="font-bold">Parts learners can use</h3>
                {b.parts.map((p, i) => (
                    <div key={i} className="flex flex-wrap items-center gap-2 rounded-xl border p-2 text-sm">
                        <Select aria-label="Part" className="!w-auto" value={p.kind} disabled={ro} onChange={(e) => set({ parts: b.parts.map((x, k) => (k === i ? { ...x, kind: e.target.value as PartKind } : x)) })}>{KINDS.map((k) => <option key={k}>{k}</option>)}</Select>
                        {MATERIALS.map((m) => (
                            <label key={m} className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={p.materials.includes(m)} onChange={(e) => set({ parts: b.parts.map((x, k) => (k === i ? { ...x, materials: e.target.checked ? [...x.materials, m] : x.materials.filter((y) => y !== m) } : x)) })} />{m}</label>
                        ))}
                        {(p.kind === 'beam' || p.kind === 'pier') && <label className="flex items-center gap-1">sizes <input aria-label="Sizes" className="w-24 rounded border px-1" disabled={ro} value={(p.lengths ?? [1, 2, 3, 4]).join(',')} onChange={(e) => set({ parts: b.parts.map((x, k) => (k === i ? { ...x, lengths: e.target.value.split(',').map(Number).filter((n) => n >= 1 && n <= 4) } : x)) })} /></label>}
                        {p.kind === 'beam' && <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={(p.depths ?? [1]).includes(2)} onChange={(e) => set({ parts: b.parts.map((x, k) => (k === i ? { ...x, depths: e.target.checked ? [1, 2] : [1] } : x)) })} />2 deep</label>}
                        {canEdit && b.parts.length > 1 && <button type="button" className="underline" onClick={() => set({ parts: b.parts.filter((_, k) => k !== i) })}>remove</button>}
                    </div>
                ))}
                {canEdit && <button type="button" className="text-sm font-bold underline" onClick={() => set({ parts: [...b.parts, { kind: 'block', materials: ['stone'] }] })}>Add a part type</button>}
            </section>

            <section className="space-y-2">
                <h3 className="font-bold">Tests</h3>
                <div className="flex flex-wrap gap-4 text-sm">
                    <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={!!testOf('reach')} onChange={(e) => setTest('reach', e.target.checked ? {} : null)} /> Road reaches across</label>
                    <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={!!testOf('load')} onChange={(e) => setTest('load', e.target.checked ? { load: 10 } : null)} /> Load</label>
                    {testOf('load') && <input aria-label="Load" type="number" className="w-16 rounded border px-1" disabled={ro} value={testOf('load')!.load} onChange={(e) => setTest('load', { load: Number(e.target.value) })} />}
                    <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={!!testOf('stability')} onChange={(e) => setTest('stability', e.target.checked ? { height: 5 } : null)} /> Stands, height</label>
                    {testOf('stability') && <input aria-label="Height" type="number" className="w-16 rounded border px-1" disabled={ro} value={testOf('stability')!.height} onChange={(e) => setTest('stability', { height: Number(e.target.value) })} />}
                    <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={!!testOf('limit')} onChange={(e) => setTest('limit', e.target.checked ? { budget: 20 } : null)} /> Limit</label>
                    {testOf('limit') && <>
                        <input aria-label="Most parts" placeholder="parts" type="number" className="w-20 rounded border px-1" disabled={ro} value={testOf('limit')!.parts ?? ''} onChange={(e) => setTest('limit', { ...(testOf('limit')!.budget ? { budget: testOf('limit')!.budget } : {}), ...(e.target.value ? { parts: Number(e.target.value) } : {}) })} />
                        <input aria-label="Budget" placeholder="budget" type="number" className="w-20 rounded border px-1" disabled={ro} value={testOf('limit')!.budget ?? ''} onChange={(e) => setTest('limit', { ...(testOf('limit')!.parts ? { parts: testOf('limit')!.parts } : {}), ...(e.target.value ? { budget: Number(e.target.value) } : {}) })} />
                    </>}
                </div>
            </section>

            <section className="space-y-2">
                <h3 className="font-bold">Steps (with live checks and hints)</h3>
                {b.steps.map((s, i) => (
                    <div key={i} className="space-y-2 rounded-xl border p-2">
                        <Pair label={`Step ${i + 1}`} value={s.text} onChange={(v) => set({ steps: b.steps.map((x, k) => (k === i ? { ...x, text: v } : x)) })} disabled={ro} />
                        <Pair label={`Hint ${i + 1}`} value={s.hint} onChange={(v) => set({ steps: b.steps.map((x, k) => (k === i ? { ...x, hint: v } : x)) })} disabled={ro} />
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span>Ticks when</span>
                            <Select aria-label="Check" className="!w-auto" value={s.check?.key ?? ''} disabled={ro} onChange={(e) => {
                                const key = e.target.value;
                                const check: Check = key === '' ? null : key === 'placed' ? { key, kind: 'pier', min: 1 } : (b.tests.find((x) => x.key === key) as Check) ?? { key };
                                set({ steps: b.steps.map((x, k) => (k === i ? { ...x, check } : x)) });
                            }}>
                                <option value="">no live check</option><option value="placed">a part is placed</option><option value="reach">road reaches across</option><option value="load">it holds the load</option><option value="stability">it stands</option><option value="limit">within the limit</option>
                            </Select>
                            {s.check?.key === 'placed' && <>
                                <Select aria-label="Which part" className="!w-auto" value={s.check.kind} disabled={ro} onChange={(e) => set({ steps: b.steps.map((x, k) => (k === i ? { ...x, check: { ...x.check!, kind: e.target.value } } : x)) })}>{KINDS.map((k) => <option key={k}>{k}</option>)}</Select>
                                <input aria-label="How many" type="number" min={1} className="w-16 rounded border px-1" disabled={ro} value={s.check.min} onChange={(e) => set({ steps: b.steps.map((x, k) => (k === i ? { ...x, check: { ...x.check!, min: Number(e.target.value) } } : x)) })} />
                            </>}
                            {canEdit && b.steps.length > 1 && <button type="button" className="underline" onClick={() => set({ steps: b.steps.filter((_, k) => k !== i) })}>remove</button>}
                        </div>
                    </div>
                ))}
                {canEdit && b.steps.length < 6 && <button type="button" className="text-sm font-bold underline" onClick={() => set({ steps: [...b.steps, { text: { en: '', zu: '' }, hint: { en: '', zu: '' }, check: null }] })}>Add a step</button>}
            </section>

            <section className="space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="font-bold">Preview and reference solution</h3>
                    <div className="flex gap-1 text-sm">
                        {(['solution', 'start'] as const).map((k) => <button key={k} type="button" onClick={() => setTarget(k)} className={`rounded-full border px-3 py-1 font-bold ${target === k ? 'bg-lumora-yellow' : ''}`}>{k === 'solution' ? `Reference solution (${b.solution.length})` : `Starting parts (${b.start.length})`}</button>)}
                    </div>
                </div>
                <div className="overflow-hidden rounded-2xl border"><View2D scene={scene} design={design} cursor={null} tool={tool} weak={[]} testing={false} onCell={onCell} label="Preview" /></div>
                {canEdit && (
                    <div className="flex flex-wrap gap-1 text-xs">
                        {tools.map((tl, i) => (
                            <button key={i} type="button" onClick={() => { setRemoving(false); setTool(tl); }} className={`rounded-full border px-2 py-1 font-bold ${!removing && tool && JSON.stringify(tl) === JSON.stringify(tool) ? 'bg-lumora-yellow' : ''}`}>
                                {tl.kind} {tl.material} {tl.kind === 'beam' || tl.kind === 'pier' ? tl.length : ''}{tl.depth === 2 ? '×2' : ''}
                            </button>
                        ))}
                        <button type="button" onClick={() => setRemoving(!removing)} className={`rounded-full border px-2 py-1 font-bold ${removing ? 'bg-lumora-yellow' : ''}`}>remove</button>
                        <button type="button" onClick={() => set({ [target]: [] } as Partial<ChallengeBody>)} className="rounded-full border px-2 py-1 font-bold">clear</button>
                    </div>
                )}
                <div className={`rounded-xl p-3 text-sm ${solutionResult.passed ? 'bg-emerald-50' : 'bg-amber-50'}`}>
                    <p className="font-bold">{solutionResult.passed ? 'Reference solution passes every test ✓' : 'Reference solution does not pass yet'}</p>
                    <ul>{solutionResult.checks.map((c, i) => <li key={i}>{c.passed ? '✅' : '⚠️'} {tr(c.message as 'workbench.check.load', c.params)}</li>)}</ul>
                    {target === 'start' && <p className="mt-1 text-lumora-muted">Starting parts are already placed when the learner begins. The reference solution is the full design that must pass.</p>}
                </div>
            </section>

            {models.length > 0 && (
                <section className="space-y-1">
                    <h3 className="font-bold">3D models (approved only)</h3>
                    {models.map((m) => <label key={m.uuid} className="mr-4 inline-flex items-center gap-1 text-sm"><input type="checkbox" disabled={ro} checked={b.model_ids.includes(m.uuid)} onChange={(e) => set({ model_ids: e.target.checked ? [...b.model_ids, m.uuid] : b.model_ids.filter((x) => x !== m.uuid) })} />{m.name}</label>)}
                </section>
            )}
        </Card>
    );
}

function Models({ models, canEdit }: { models: Model[]; canEdit: boolean }) {
    const form = useForm<{ name: string; file: File | null; licence: string; source_url: string; attribution: string; proof: File | null }>({ name: '', file: null, licence: 'cc0', source_url: '', attribution: '', proof: null });
    return (
        <Card className="space-y-3">
            <h2 className="font-display text-xl font-extrabold">3D models</h2>
            <p className="text-sm text-lumora-muted">Launch parts are drawn in code and need no licence. Any uploaded model (binary glTF, .glb, up to 2 MB) needs a licence record, and only approved models can be used in challenges.</p>
            {canEdit && (
                <form className="flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); form.post('/hq/skills/models', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() }); }}>
                    <Field label="Name" htmlFor="m-name"><TextInput id="m-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                    <Field label="File (.glb)" htmlFor="m-file"><input id="m-file" type="file" accept=".glb,model/gltf-binary" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} /></Field>
                    <Field label="Licence" htmlFor="m-lic"><Select id="m-lic" value={form.data.licence} onChange={(e) => form.setData('licence', e.target.value)}><option value="cc0">CC0 (public domain)</option><option value="cc-by">CC BY (credit needed)</option><option value="purchased">Purchased</option><option value="own">Made by Lumora</option></Select></Field>
                    <Field label="Source link" htmlFor="m-src"><TextInput id="m-src" value={form.data.source_url} placeholder="https://" onChange={(e) => form.setData('source_url', e.target.value)} /></Field>
                    {form.data.licence === 'cc-by' && <Field label="Credit line" htmlFor="m-att"><TextInput id="m-att" value={form.data.attribution} onChange={(e) => form.setData('attribution', e.target.value)} /></Field>}
                    {form.data.licence === 'purchased' && <Field label="Proof of purchase" htmlFor="m-proof"><input id="m-proof" type="file" accept=".pdf,.png,.jpg,.jpeg" onChange={(e) => form.setData('proof', e.target.files?.[0] ?? null)} /></Field>}
                    <Button type="submit" disabled={form.processing}>Upload</Button>
                </form>
            )}
            {Object.keys(form.errors).length > 0 && <Alert tone="error">{Object.values(form.errors)[0]}</Alert>}
            {models.length === 0 ? <p className="text-sm">No models uploaded.</p> : (
                <table className="w-full text-sm">
                    <thead><tr className="text-left text-xs text-lumora-muted"><th>Name</th><th>Licence</th><th>Source</th><th>Size</th><th>Status</th><th /></tr></thead>
                    <tbody>{models.map((m) => (
                        <tr key={m.uuid} className="border-t">
                            <td className="py-1">{m.name}</td><td>{m.licence}{m.attribution ? ` · ${m.attribution}` : ''}{m.has_proof ? ' · proof on file' : ''}</td>
                            <td>{m.source_url ? <a className="underline" href={m.source_url} target="_blank" rel="noreferrer noopener">link</a> : '—'}</td>
                            <td>{Math.round(m.bytes / 1024)} KB</td>
                            <td><span className={`rounded-full px-2 text-xs font-bold ${tone(m.status)}`}>{m.status}</span>{m.approved_by ? ` by ${m.approved_by}` : ''}</td>
                            <td className="text-right">{canEdit && (m.status === 'approved'
                                ? <button type="button" className="underline" onClick={() => router.post(`/hq/skills/models/${m.uuid}/status`, { status: 'withdrawn' }, { preserveScroll: true })}>Withdraw</button>
                                : <button type="button" className="underline" onClick={() => router.post(`/hq/skills/models/${m.uuid}/status`, { status: 'approved' }, { preserveScroll: true })}>Approve</button>)}</td>
                        </tr>
                    ))}</tbody>
                </table>
            )}
        </Card>
    );
}

type Variable = LabScene['variables'][number];
interface LabForm { title: T; brief: T; minutes: number; status: string; model: LabModel; variables: Variable[]; trials_min: number; one_change: boolean; question: T; options: T[]; correct: number; steps: Step[]; trials: { inputs: Record<string, number> }[]; answer: number | null }
const DEFAULT_VARS: Record<LabModel, Variable[]> = {
    pendulum: [{ key: 'length', min: 10, max: 200, step: 10, unit: 'cm', start: 50 }, { key: 'mass', min: 50, max: 500, step: 50, unit: 'g', start: 100 }],
    plant: [{ key: 'light', min: 0, max: 16, step: 2, unit: 'h', start: 8 }, { key: 'water', min: 0, max: 200, step: 25, unit: 'ml', start: 50 }],
    dissolve: [{ key: 'temperature', min: 10, max: 90, step: 10, unit: '°C', start: 20 }, { key: 'stirs', min: 0, max: 60, step: 10, unit: '/min', start: 0 }],
    shadow: [{ key: 'height', min: 20, max: 200, step: 20, unit: 'cm', start: 100 }, { key: 'angle', min: 10, max: 80, step: 10, unit: '°', start: 40 }],
    float: [{ key: 'mass', min: 20, max: 400, step: 20, unit: 'g', start: 100 }, { key: 'volume', min: 20, max: 400, step: 20, unit: 'cm³', start: 200 }],
};

/** HQ lab editor (Sprint 10A): model, variable ranges, question, steps, and reference trials run on the same model learners use. */
function LabEditor({ levelId, initial, canEdit }: { levelId: number; initial: Props['selected']; canEdit: boolean }) {
    const [f, setF] = useState<LabForm>(() => {
        if (initial && initial.engine === 'lab') {
            const scene = initial.scene as unknown as LabScene;
            const tests = initial.tests as unknown as LabTest[];
            const trialsTest = tests.find((t) => t.key === 'trials') as { min: number; one_change?: boolean } | undefined;
            const answer = tests.find((t) => t.key === 'answer') as { question: T; options: T[]; correct: number } | undefined;
            const sol = (initial.solution ?? { trials: [], answer: null }) as { trials: { inputs: Record<string, number> }[]; answer: number | null };
            return { title: initial.title, brief: initial.brief, minutes: initial.minutes, status: initial.status, model: scene.model, variables: scene.variables, trials_min: trialsTest?.min ?? 3, one_change: !!trialsTest?.one_change,
                question: answer?.question ?? { en: '', zu: '' }, options: answer?.options ?? [{ en: '', zu: '' }, { en: '', zu: '' }], correct: answer?.correct ?? 0,
                steps: initial.steps.map((s) => ({ ...s, hint: s.hint ?? { en: '', zu: '' } })), trials: sol.trials, answer: sol.answer };
        }
        return { title: { en: '', zu: '' }, brief: { en: '', zu: '' }, minutes: 8, status: 'draft', model: 'pendulum', variables: DEFAULT_VARS.pendulum, trials_min: 3, one_change: true,
            question: { en: '', zu: '' }, options: [{ en: '', zu: '' }, { en: '', zu: '' }, { en: '', zu: '' }], correct: 0,
            steps: [{ text: { en: 'Run your first trial.', zu: 'Yenza isivivinyo sakho sokuqala.' }, hint: { en: '', zu: '' }, check: { key: 'trials', min: 1 } }], trials: [], answer: null };
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [inputs, setInputs] = useState<Record<string, number>>(() => Object.fromEntries(f.variables.map((v) => [v.key, v.start])));
    const set = (patch: Partial<LabForm>) => setF({ ...f, ...patch });
    const scene: LabScene = { model: f.model, variables: f.variables };
    const tests: LabTest[] = [{ key: 'trials', min: f.trials_min, one_change: f.one_change }, { key: 'answer', correct: f.correct }];
    const result = checkLab(scene, { trials: f.trials, answer: f.answer }, tests);
    const ro = !canEdit;
    const save = () => router.visit(initial ? `/hq/skills/challenges/${initial.uuid}` : '/hq/skills/challenges', {
        method: initial ? 'put' : 'post', preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>),
        data: { level_id: levelId, challenge: { engine: 'lab', title: f.title, brief: f.brief, minutes: f.minutes, status: f.status, scene, trials_min: f.trials_min, one_change: f.one_change,
            question: f.question, options: f.options, correct: f.correct, steps: f.steps, solution: { trials: f.trials, answer: f.answer } } } as never,
    });
    return (
        <Card className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-display text-xl font-extrabold">🔬 {initial ? `${initial.title.en} · v${initial.version}` : 'New lab'}</h2>
                {canEdit && <div className="flex items-center gap-2">
                    <Select aria-label="Status" value={f.status} onChange={(e) => set({ status: e.target.value })}><option>draft</option><option>published</option><option>withdrawn</option></Select>
                    <Button onClick={save} disabled={f.status === 'published' && !result.passed}>Save</Button>
                </div>}
            </div>
            {f.status === 'published' && !result.passed && <Alert tone="warning">The reference trials and answer must pass before this can be published.</Alert>}
            {Object.keys(errors).length > 0 && <Alert tone="error">{Object.entries(errors)[0]!.join(': ')}</Alert>}
            <Pair label="Title" value={f.title} onChange={(v) => set({ title: v })} disabled={ro} />
            <Pair label="Brief (read aloud)" value={f.brief} onChange={(v) => set({ brief: v })} long disabled={ro} />
            <section className="space-y-2">
                <h3 className="font-bold">Model and variables</h3>
                <Select aria-label="Model" className="!w-auto" value={f.model} disabled={ro} onChange={(e) => { const m = e.target.value as LabModel; setF({ ...f, model: m, variables: DEFAULT_VARS[m], trials: [] }); setInputs(Object.fromEntries(DEFAULT_VARS[m].map((v) => [v.key, v.start]))); }}>
                    {(Object.keys(LAB_MODELS) as LabModel[]).map((m) => <option key={m} value={m}>{m}</option>)}
                </Select>
                {f.variables.map((v, i) => (
                    <div key={v.key} className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="w-28 font-bold">{v.key} ({v.unit})</span>
                        {(['min', 'max', 'step', 'start'] as const).map((k) => <label key={k} className="flex items-center gap-1">{k}<input type="number" className="w-20 rounded border px-1" disabled={ro} value={v[k]} onChange={(e) => set({ variables: f.variables.map((x, j) => (j === i ? { ...x, [k]: Number(e.target.value) } : x)), trials: [] })} /></label>)}
                    </div>
                ))}
            </section>
            <section className="space-y-2">
                <h3 className="font-bold">Question</h3>
                <Pair label="Question" value={f.question} onChange={(v) => set({ question: v })} disabled={ro} />
                {f.options.map((o, i) => (
                    <div key={i} className="flex items-start gap-2">
                        <input type="radio" aria-label={`Option ${i + 1} is correct`} name="correct" className="mt-8" disabled={ro} checked={f.correct === i} onChange={() => set({ correct: i })} />
                        <div className="flex-1"><Pair label={`Option ${i + 1}`} value={o} onChange={(v) => set({ options: f.options.map((x, j) => (j === i ? v : x)) })} disabled={ro} /></div>
                    </div>
                ))}
                <div className="flex flex-wrap gap-4 text-sm">
                    <label className="flex items-center gap-1">Fewest trials <input type="number" min={1} max={10} className="w-16 rounded border px-1" disabled={ro} value={f.trials_min} onChange={(e) => set({ trials_min: Number(e.target.value) })} /></label>
                    <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={f.one_change} onChange={(e) => set({ one_change: e.target.checked })} /> Needs a fair test (two trials that differ in one thing)</label>
                    {canEdit && f.options.length < 4 && <button type="button" className="underline" onClick={() => set({ options: [...f.options, { en: '', zu: '' }] })}>Add option</button>}
                </div>
            </section>
            <section className="space-y-2">
                <h3 className="font-bold">Steps</h3>
                {f.steps.map((s, i) => (
                    <div key={i} className="space-y-2 rounded-xl border p-2">
                        <Pair label={`Step ${i + 1}`} value={s.text} onChange={(v) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, text: v } : x)) })} disabled={ro} />
                        <Pair label={`Hint ${i + 1}`} value={s.hint} onChange={(v) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, hint: v } : x)) })} disabled={ro} />
                        <label className="flex items-center gap-2 text-sm">Ticks after <input type="number" min={0} max={10} className="w-16 rounded border px-1" disabled={ro} value={s.check?.min ?? 0}
                            onChange={(e) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, check: Number(e.target.value) > 0 ? { key: 'trials', min: Number(e.target.value) } : null } : x)) })} /> trials (0 = no live check)</label>
                    </div>
                ))}
                {canEdit && f.steps.length < 6 && <button type="button" className="text-sm font-bold underline" onClick={() => set({ steps: [...f.steps, { text: { en: '', zu: '' }, hint: { en: '', zu: '' }, check: null }] })}>Add a step</button>}
            </section>
            <section className="space-y-2">
                <h3 className="font-bold">Reference trials and answer</h3>
                <div className="flex flex-wrap items-end gap-3 text-sm">
                    {f.variables.map((v) => <label key={v.key} className="flex flex-col">{v.key}: {inputs[v.key]} {v.unit}<input type="range" min={v.min} max={v.max} step={v.step} value={inputs[v.key] ?? v.start} onChange={(e) => setInputs({ ...inputs, [v.key]: Number(e.target.value) })} /></label>)}
                    {canEdit && <Button variant="ghost" onClick={() => set({ trials: [...f.trials, { inputs: { ...inputs } }] })}>Add trial</Button>}
                    {canEdit && <Button variant="ghost" onClick={() => set({ trials: [] })}>Clear</Button>}
                </div>
                <table className="text-sm"><thead><tr>{f.variables.map((v) => <th key={v.key} className="px-2 text-left">{v.key}</th>)}{LAB_MODELS[f.model].outputs.map((o) => <th key={o.key} className="px-2 text-left">{o.key}</th>)}</tr></thead>
                    <tbody>{f.trials.map((t, i) => { const out = runLab(f.model, t.inputs); return <tr key={i}>{f.variables.map((v) => <td key={v.key} className="px-2">{t.inputs[v.key]}</td>)}{LAB_MODELS[f.model].outputs.map((o) => <td key={o.key} className="px-2">{out[o.key]}</td>)}</tr>; })}</tbody></table>
                <label className="flex items-center gap-2 text-sm">Reference answer
                    <Select aria-label="Reference answer" className="!w-auto" value={f.answer ?? ''} disabled={ro} onChange={(e) => set({ answer: e.target.value === '' ? null : Number(e.target.value) })}>
                        <option value="">none</option>{f.options.map((o, i) => <option key={i} value={i}>{i + 1}. {o.en}</option>)}
                    </Select></label>
                <div className={`rounded-xl p-3 text-sm ${result.passed ? 'bg-emerald-50' : 'bg-amber-50'}`}>
                    <p className="font-bold">{result.passed ? 'Reference trials and answer pass ✓' : 'Reference does not pass yet'}</p>
                    <ul>{result.checks.map((c, i) => <li key={i}>{c.passed ? '✅' : '⚠️'} {tr(c.message as 'workbench.lab.trials', c.params)}</li>)}</ul>
                </div>
            </section>
        </Card>
    );
}

/** HQ Make & show editor (Sprint 10B): the brief, materials, safety note, evidence kinds and steps. No reference solution: each learner's evidence is checked automatically. */
function MakeEditor({ levelId, initial, canEdit }: { levelId: number; initial: Props['selected']; canEdit: boolean }) {
    type Brief = { materials?: T[]; safety?: T; evidence?: { kinds?: string[] } };
    const scene = (initial?.engine === 'make' ? initial.scene : {}) as Brief;
    const tests = (initial?.engine === 'make' ? initial.tests : []) as { key: string; min?: number; min_words?: number }[];
    const [f, setF] = useState(() => ({
        title: initial?.title ?? { en: '', zu: '' }, brief: initial?.brief ?? { en: '', zu: '' }, minutes: initial?.minutes ?? 30, status: initial?.status ?? 'draft',
        materials: scene.materials ?? [{ en: '', zu: '' }], safety: scene.safety ?? { en: '', zu: '' }, kinds: scene.evidence?.kinds ?? ['photo'],
        evidence_min: tests.find((x) => x.key === 'evidence')?.min ?? 1, reflection_words: tests.find((x) => x.key === 'reflection')?.min_words ?? 8,
        steps: (initial?.steps ?? [{ text: { en: '', zu: '' }, hint: { en: '', zu: '' }, check: { key: 'evidence', min: 1 } }]).map((s) => ({ ...s, hint: s.hint ?? { en: '', zu: '' } })) as Step[],
    }));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (patch: Partial<typeof f>) => setF({ ...f, ...patch });
    const ro = !canEdit;
    const save = () => router.visit(initial ? `/hq/skills/challenges/${initial.uuid}` : '/hq/skills/challenges', {
        method: initial ? 'put' : 'post', preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>),
        data: { level_id: levelId, challenge: { engine: 'make', ...f } } as never,
    });
    return (
        <Card className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-display text-xl font-extrabold">🎨 {initial ? `${initial.title.en} · v${initial.version}` : 'New make'}</h2>
                {canEdit && <div className="flex items-center gap-2">
                    <Select aria-label="Status" value={f.status} onChange={(e) => set({ status: e.target.value })}><option>draft</option><option>published</option><option>withdrawn</option></Select>
                    <Button onClick={save}>Save</Button>
                </div>}
            </div>
            <p className="text-sm text-lumora-muted">Learners make this at home and share evidence. Every photo, video frame and voice note is checked automatically (it matches the task, it is safe, no faces or personal details); nothing that fails is shown to anyone.</p>
            {Object.keys(errors).length > 0 && <Alert tone="error">{Object.entries(errors)[0]!.join(': ')}</Alert>}
            <Pair label="Title" value={f.title} onChange={(v) => set({ title: v })} disabled={ro} />
            <Pair label="What to make (read aloud)" value={f.brief} onChange={(v) => set({ brief: v })} long disabled={ro} />
            <section className="space-y-2">
                <h3 className="font-bold">Materials (everyday, free or cheap)</h3>
                {f.materials.map((m, i) => <Pair key={i} label={`Material ${i + 1}`} value={m} onChange={(v) => set({ materials: f.materials.map((x, j) => (j === i ? v : x)) })} disabled={ro} />)}
                {canEdit && f.materials.length < 8 && <button type="button" className="text-sm font-bold underline" onClick={() => set({ materials: [...f.materials, { en: '', zu: '' }] })}>Add material</button>}
                <Pair label="Safety note" value={f.safety} onChange={(v) => set({ safety: v })} disabled={ro} />
            </section>
            <section className="flex flex-wrap items-center gap-4 text-sm">
                <span className="font-bold">Evidence</span>
                {['photo', 'video', 'voice'].map((k) => <label key={k} className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={f.kinds.includes(k)} onChange={(e) => set({ kinds: e.target.checked ? [...f.kinds, k] : f.kinds.filter((x) => x !== k) })} />{k}</label>)}
                <label className="flex items-center gap-1">at least <input type="number" min={1} max={5} className="w-14 rounded border px-1" disabled={ro} value={f.evidence_min} onChange={(e) => set({ evidence_min: Number(e.target.value) })} /> checked</label>
                <label className="flex items-center gap-1">reflection words <input type="number" min={0} max={80} className="w-14 rounded border px-1" disabled={ro} value={f.reflection_words} onChange={(e) => set({ reflection_words: Number(e.target.value) })} /></label>
                <label className="flex items-center gap-1">minutes <input type="number" min={5} max={120} className="w-16 rounded border px-1" disabled={ro} value={f.minutes} onChange={(e) => set({ minutes: Number(e.target.value) })} /></label>
            </section>
            <section className="space-y-2">
                <h3 className="font-bold">Steps</h3>
                {f.steps.map((s, i) => (
                    <div key={i} className="space-y-2 rounded-xl border p-2">
                        <Pair label={`Step ${i + 1}`} value={s.text} onChange={(v) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, text: v } : x)) })} disabled={ro} />
                        <Pair label={`Hint ${i + 1}`} value={s.hint} onChange={(v) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, hint: v } : x)) })} disabled={ro} />
                        <Select aria-label="Ticks when" className="!w-auto" disabled={ro} value={s.check?.key ?? ''} onChange={(e) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, check: e.target.value === 'evidence' ? { key: 'evidence', min: 1 } : e.target.value === 'reflection' ? { key: 'reflection', min_words: f.reflection_words || 8 } as Check : null } : x)) })}>
                            <option value="">no live check</option><option value="evidence">evidence is checked</option><option value="reflection">reflection is written</option>
                        </Select>
                    </div>
                ))}
                {canEdit && f.steps.length < 6 && <button type="button" className="text-sm font-bold underline" onClick={() => set({ steps: [...f.steps, { text: { en: '', zu: '' }, hint: { en: '', zu: '' }, check: null }] })}>Add a step</button>}
            </section>
        </Card>
    );
}

/** HQ venture-builder editor (Sprint 23A): which steps, which checks, and a reference plan that must pass before publishing. */
function VentureEditor({ levelId, initial, canEdit }: { levelId: number; initial: Props['selected']; canEdit: boolean }) {
    const mine = initial?.engine === 'venture';
    const scene = (mine ? initial.scene : { sections: ['idea'] }) as unknown as VentureScene;
    const initialTests = (mine ? initial.tests : [{ key: 'idea' }]) as unknown as VentureTest[];
    const [f, setF] = useState(() => ({
        title: initial?.title ?? { en: '', zu: '' }, brief: initial?.brief ?? { en: '', zu: '' }, minutes: initial?.minutes ?? 10, status: initial?.status ?? 'draft',
        sections: scene.sections, tests: initialTests,
        steps: (initial?.steps ?? [{ text: { en: '', zu: '' }, hint: { en: '', zu: '' }, check: null }]).map((s) => ({ ...s, hint: s.hint ?? { en: '', zu: '' } })) as Step[],
        solution: { ...blankVenture(), ...((mine ? initial.solution : {}) as Partial<VenturePlan>) } as VenturePlan,
    }));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (patch: Partial<typeof f>) => setF({ ...f, ...patch });
    const ro = !canEdit;
    const result = checkVenture({ sections: f.sections }, f.solution, f.tests);
    const test = (key: VentureSection) => f.tests.find((x) => x.key === key) as Record<string, unknown> | undefined;
    const setTest = (key: VentureSection, on: boolean, patch: Record<string, unknown> = {}) => {
        const others = f.tests.filter((x) => x.key !== key);
        set({ tests: on ? [...others, { ...(test(key) ?? { key, ...(key === 'pitch' ? { min: 40, max: 150 } : {}) }), ...patch } as VentureTest] : others });
    };
    const sol = f.solution;
    const setSol = (p: Partial<VenturePlan>) => set({ solution: { ...sol, ...p } });
    const numIn = (v: number | null | undefined, on: (n: number | null) => void, label: string) => (
        <label className="text-xs font-bold">{label}<input type="number" min={0} step="0.01" className="mt-0.5 block w-28 rounded border px-2 py-1" disabled={ro} value={v ?? ''} onChange={(e) => on(e.target.value === '' ? null : Number(e.target.value))} /></label>
    );
    const save = () => router.visit(initial ? `/hq/skills/challenges/${initial.uuid}` : '/hq/skills/challenges', {
        method: initial ? 'put' : 'post', preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>),
        data: { level_id: levelId, challenge: { engine: 'venture', title: f.title, brief: f.brief, minutes: f.minutes, status: f.status, scene: { sections: f.sections }, tests: f.tests, steps: f.steps, solution: f.solution } } as never,
    });
    return (
        <Card className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-display text-xl font-extrabold">💡 {initial ? `${initial.title.en} · v${initial.version}` : 'New venture'}</h2>
                {canEdit && <div className="flex items-center gap-2">
                    <Select aria-label="Status" value={f.status} onChange={(e) => set({ status: e.target.value })}><option>draft</option><option>published</option><option>withdrawn</option></Select>
                    <Button onClick={save}>Save</Button>
                </div>}
            </div>
            <p className="text-sm text-lumora-muted">Learners plan a practice business: idea → customer → price → pitch. Checks run the same in the browser, the app and on the server; Lum's feedback never decides the pass.</p>
            {Object.keys(errors).length > 0 && <Alert tone="error">{Object.entries(errors)[0]!.join(': ')}</Alert>}
            <Pair label="Title" value={f.title} onChange={(v) => set({ title: v })} disabled={ro} />
            <Pair label="Brief (read aloud)" value={f.brief} onChange={(v) => set({ brief: v })} long disabled={ro} />
            <section className="space-y-2 text-sm">
                <h3 className="font-bold">Steps switched on, and their checks</h3>
                {VENTURE_SECTIONS.map((s) => {
                    const on = f.sections.includes(s);
                    const tt = test(s);
                    return (
                        <div key={s} className="flex flex-wrap items-center gap-3 rounded-xl border p-2">
                            <label className="flex w-28 items-center gap-1 font-bold capitalize"><input type="checkbox" disabled={ro} checked={on} onChange={(e) => { const sections = e.target.checked ? VENTURE_SECTIONS.filter((x) => x === s || f.sections.includes(x)) : f.sections.filter((x) => x !== s); setF({ ...f, sections, tests: e.target.checked ? f.tests : f.tests.filter((x) => x.key !== s) }); }} />{s}</label>
                            {on && <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={!!tt} onChange={(e) => setTest(s, e.target.checked)} />checked</label>}
                            {on && tt && s === 'customer' && <label className="flex items-center gap-1">conversations <input type="number" min={0} max={6} className="w-14 rounded border px-1" disabled={ro} value={Number(tt.notes ?? 0)} onChange={(e) => setTest(s, true, { notes: Number(e.target.value) || undefined })} /></label>}
                            {on && tt && s === 'price' && <>
                                <label className="flex items-center gap-1">min margin % <input type="number" min={0} max={90} className="w-14 rounded border px-1" disabled={ro} value={Number(tt.margin ?? 0)} onChange={(e) => setTest(s, true, { margin: Number(e.target.value) || undefined })} /></label>
                                <label className="flex items-center gap-1"><input type="checkbox" disabled={ro} checked={!!tt.breakeven} onChange={(e) => setTest(s, true, { breakeven: e.target.checked || undefined })} />break even within expected sales</label>
                            </>}
                            {on && tt && s === 'pitch' && <>
                                <label className="flex items-center gap-1">words <input type="number" min={5} max={300} className="w-14 rounded border px-1" disabled={ro} value={Number(tt.min ?? 40)} onChange={(e) => setTest(s, true, { min: Number(e.target.value) })} /></label>
                                <label className="flex items-center gap-1">to <input type="number" min={10} max={300} className="w-14 rounded border px-1" disabled={ro} value={Number(tt.max ?? 150)} onChange={(e) => setTest(s, true, { max: Number(e.target.value) })} /></label>
                            </>}
                        </div>
                    );
                })}
                <label className="flex items-center gap-1">minutes <input type="number" min={2} max={30} className="w-16 rounded border px-1" disabled={ro} value={f.minutes} onChange={(e) => set({ minutes: Number(e.target.value) })} /></label>
            </section>
            <section className="space-y-2">
                <h3 className="font-bold">Reference plan (must pass to publish; learners never see it)</h3>
                <div className="grid gap-2 sm:grid-cols-3">
                    <TextInput aria-label="Name" placeholder="Business name" disabled={ro} value={sol.idea.name} onChange={(e) => setSol({ idea: { ...sol.idea, name: e.target.value } })} />
                    <TextInput aria-label="Problem" placeholder="Problem" disabled={ro} value={sol.idea.problem} onChange={(e) => setSol({ idea: { ...sol.idea, problem: e.target.value } })} />
                    <TextInput aria-label="Solution" placeholder="Solution" disabled={ro} value={sol.idea.solution} onChange={(e) => setSol({ idea: { ...sol.idea, solution: e.target.value } })} />
                    <TextInput aria-label="Customer" placeholder="Who will buy" disabled={ro} value={sol.customer.who} onChange={(e) => setSol({ customer: { ...sol.customer, who: e.target.value } })} />
                </div>
                <textarea aria-label="Conversations" placeholder="One per line: person: what they said" rows={3} className="block w-full rounded-xl border p-2 text-sm" disabled={ro}
                    value={sol.customer.notes.map((n) => `${n.person}: ${n.said}`).join('\n')}
                    onChange={(e) => setSol({ customer: { ...sol.customer, notes: e.target.value.split('\n').slice(0, 6).map((l) => { const [p, ...r] = l.split(':'); return { person: (p ?? '').trim(), said: r.join(':').trim() }; }) } })} />
                <div className="flex flex-wrap gap-3">
                    {numIn(sol.price.cost, (n) => setSol({ price: { ...sol.price, cost: n } }), 'Cost (R)')}
                    {numIn(sol.price.price, (n) => setSol({ price: { ...sol.price, price: n } }), 'Price (R)')}
                    {numIn(sol.price.fixed, (n) => setSol({ price: { ...sol.price, fixed: n } }), 'Fixed / month (R)')}
                    {numIn(sol.price.units, (n) => setSol({ price: { ...sol.price, units: n === null ? null : Math.trunc(n) } }), 'Sales / month')}
                </div>
                <textarea aria-label="Pitch" placeholder="Pitch" rows={3} className="block w-full rounded-xl border p-2 text-sm" disabled={ro} value={sol.pitch} onChange={(e) => setSol({ pitch: e.target.value })} />
                <div className={`rounded-xl p-3 text-sm ${result.passed ? 'bg-emerald-50' : 'bg-amber-50'}`} aria-live="polite">
                    <p className="font-bold">{result.passed ? 'Reference plan passes ✓' : 'Reference plan does not pass yet'}</p>
                    <ul>{result.checks.map((c, i) => <li key={i}>{c.passed ? '✅' : '⚠️'} {tr(c.message as 'venture.check.idea', ventureVars(c))}</li>)}</ul>
                </div>
            </section>
            <section className="space-y-2">
                <h3 className="font-bold">Steps</h3>
                {f.steps.map((s, i) => (
                    <div key={i} className="space-y-2 rounded-xl border p-2">
                        <Pair label={`Step ${i + 1}`} value={s.text} onChange={(v) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, text: v } : x)) })} disabled={ro} />
                        <Pair label={`Hint ${i + 1}`} value={s.hint} onChange={(v) => set({ steps: f.steps.map((x, k) => (k === i ? { ...x, hint: v } : x)) })} disabled={ro} />
                    </div>
                ))}
                {canEdit && f.steps.length < 6 && <button type="button" className="text-sm font-bold underline" onClick={() => set({ steps: [...f.steps, { text: { en: '', zu: '' }, hint: { en: '', zu: '' }, check: null }] })}>Add a step</button>}
            </section>
        </Card>
    );
}
