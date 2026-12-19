import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

type T = { en: string; zu: string };
type Signal = { area: string; kind: 'interest' | 'ability'; value: number };
type Option = { label: T; icon: string | null; correct: boolean; signals: Signal[]; group?: number | null };
/** Sprint 8A/8C: sort and order play tasks carry their groups and strength signals on the item. */
type Item = { kind: 'choice' | 'ability' | 'sort' | 'order'; prompt: T; difficulty: number | null; options: Option[]; groups?: T[] | null; signals?: Signal[] | null };
type Body = { world: string; kind: string; focus: string | null; setting: string | null; minutes: number; title: T; intro: T; items: Item[] };
type Checks = Record<string, unknown> | null;
interface Row { uuid: string; title: string; kind: string; focus: string | null; setting: string | null; status: string; source: string; version: number; plays: number; checks: Checks }
interface Props {
    canEdit: boolean; world: string;
    areas: { key: string; icon: string; name: string }[];
    counts: Record<string, Record<string, number>>;
    activities: Row[];
    selected: { uuid: string; status: string; source: string; version: number; checks: Checks; body: Body; versions: { number: number; at: string; by: string }[] } | null;
    generator: { ai: boolean; images: boolean };
    images: { uuid: string; url: string | null; tags: Record<string, string>; status: string; checks: Checks }[];
}

const WORLDS: Record<string, string> = { little: 'Sunny Clay (1–7)', rising: 'Sunrise Trail (8–13)', future: 'The Studio (14–18)' };
const KINDS: Record<string, string> = { picture_choice: 'Picture choice', play: 'Play task', scenario: 'Scenario', ability: 'Puzzles', day_in: 'A day in…' };
const SETTINGS = ['township', 'rural', 'city', 'coastal'];
const tone = (s: string) => (s === 'published' ? 'bg-emerald-100 text-emerald-800' : s === 'rejected' ? 'bg-red-100 text-red-800' : s === 'withdrawn' ? 'bg-slate-200 text-slate-700' : 'bg-amber-100 text-amber-800');

const blankOption = (area: string): Option => ({ label: { en: '', zu: '' }, icon: null, correct: false, signals: [{ area, kind: 'interest', value: 0.8 }] });
const blankBody = (world: string, area: string): Body => ({
    world, kind: world === 'little' ? 'picture_choice' : 'scenario', focus: null, setting: 'township', minutes: world === 'little' ? 2 : 5,
    title: { en: '', zu: '' }, intro: { en: '', zu: '' },
    items: [0, 1, 2].map(() => ({ kind: 'choice' as const, prompt: { en: '', zu: '' }, difficulty: null, options: [blankOption(area), blankOption(area)] })),
});

const move = <X,>(list: X[], from: number, to: number): X[] => {
    const next = [...list];
    const [x] = next.splice(from, 1);
    next.splice(to, 0, x!);
    return next;
};

/** Switching an item's kind gives it what that kind needs (play tasks: 3+ things, groups, item signals). */
const retype = (item: Item, kind: Item['kind']): Item => {
    const play = kind === 'sort' || kind === 'order';
    const options = play && item.options.length < 3 ? [...item.options, { label: { en: '', zu: '' }, icon: null, correct: false, signals: [] }] : item.options;
    return {
        ...item, kind,
        groups: kind === 'sort' ? (item.groups?.length ? item.groups : [{ en: '', zu: '' }, { en: '', zu: '' }]) : null,
        signals: play ? (item.signals?.length ? item.signals : [{ area: item.options[0]?.signals[0]?.area ?? 'thinking', kind: 'ability', value: 0.8 }]) : null,
        options: options.map((o) => ({ ...o, group: kind === 'sort' ? (o.group ?? 0) : null, correct: kind === 'ability' ? o.correct : false })),
    };
};

/** HQ → Discovery (Sprint 7B): automatic activities, editor, preview and image library. */
export default function Discovery({ canEdit, world, areas, counts, activities, selected, generator, images }: Props) {
    const [creating, setCreating] = useState(false);
    const [focus, setFocus] = useState('');
    const go = (q: Record<string, string>) => router.get('/hq/discovery', { world, ...q }, { preserveScroll: true, preserveState: false });
    return (
        <HqLayout title="Discovery" actions={canEdit && (
            <div className="flex flex-wrap items-center gap-2">
                <Select aria-label="Focus area" value={focus} onChange={(e) => setFocus(e.target.value)}>
                    <option value="">Any area (least covered)</option>
                    {areas.map((a) => <option key={a.key} value={a.key}>{a.icon} {a.name}</option>)}
                </Select>
                <Button variant="ghost" disabled={!generator.ai} onClick={() => router.post('/hq/discovery/generate', { world, focus: focus || null }, { preserveScroll: true })}>Generate one now</Button>
                <Button onClick={() => { setCreating(true); router.get('/hq/discovery', { world }, { preserveState: true, preserveScroll: true }); }}>New activity</Button>
            </div>
        )}>
            <div className="max-w-7xl space-y-5">
                {!generator.ai && <Alert tone="warning">No AI provider is connected, so new activities aren’t being written. The built-in activities are live. Connect one in Integrations.</Alert>}
                <p className="text-sm text-lumora-muted">
                    Activities are written and checked automatically every Monday (moderation, a second model checks each answer’s area, settings stay balanced).
                    Pictures: {generator.images ? 'made automatically and checked by an AI that can see them.' : 'built-in illustrations until an image provider is connected in Integrations.'}
                </p>
                <nav className="flex flex-wrap gap-2" aria-label="Worlds">
                    {Object.entries(WORLDS).map(([k, label]) => (
                        <Link key={k} href={`/hq/discovery?world=${k}`} className={`rounded-xl px-3 py-2 font-bold ${k === world ? 'bg-lumora-charcoal text-white' : 'bg-white'}`}>
                            {label} · {counts[k]?.published ?? 0} live
                        </Link>
                    ))}
                </nav>
                <div className="grid gap-5 lg:grid-cols-[22rem_1fr]">
                    <Card className="max-h-[75vh] overflow-y-auto p-0">
                        <ul>
                            {activities.length === 0 && <li className="p-4 text-lumora-muted">No activities yet.</li>}
                            {activities.map((a) => (
                                <li key={a.uuid}>
                                    <button type="button" onClick={() => { setCreating(false); go({ activity: a.uuid }); }}
                                        className={`w-full border-b border-lumora-line p-3 text-left hover:bg-lumora-canvas ${selected?.uuid === a.uuid ? 'bg-lumora-canvas' : ''}`}>
                                        <span className="flex items-center gap-2">
                                            <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${tone(a.status)}`}>{a.status}</span>
                                            <span className="text-xs text-lumora-muted">{KINDS[a.kind]} · {a.setting} · {a.source} · {a.plays} plays</span>
                                        </span>
                                        <span className="mt-1 block font-bold">{a.title}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                    <div className="space-y-4">
                        {creating && canEdit && <Editor key="new" initial={blankBody(world, areas[0]?.key ?? 'thinking')} areas={areas} canEdit onSave={(body) => router.post('/hq/discovery', { body }, { preserveScroll: true, onSuccess: () => setCreating(false) })} />}
                        {!creating && selected && (
                            <>
                                <Card>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${tone(selected.status)}`}>{selected.status}</span>
                                        <span className="text-sm text-lumora-muted">Version {selected.version} · {selected.source === 'ai' ? 'written automatically' : selected.source === 'builtin' ? 'built-in' : 'written in HQ'}</span>
                                        {canEdit && (
                                            <span className="ml-auto flex gap-2">
                                                {selected.status !== 'published' && <Button onClick={() => router.post(`/hq/discovery/${selected.uuid}/status`, { status: 'published' }, { preserveScroll: true })}>Publish</Button>}
                                                {selected.status === 'published' && <Button variant="ghost" onClick={() => router.post(`/hq/discovery/${selected.uuid}/status`, { status: 'withdrawn' }, { preserveScroll: true })}>Withdraw</Button>}
                                            </span>
                                        )}
                                    </div>
                                    <ChecksView checks={selected.checks} />
                                </Card>
                                <Editor key={`${selected.uuid}-${selected.version}`} initial={selected.body} areas={areas} canEdit={canEdit} onSave={(body) => router.put(`/hq/discovery/${selected.uuid}`, { body }, { preserveScroll: true })} />
                                <Card>
                                    <h2 className="font-display text-lg font-extrabold">Versions</h2>
                                    <ul className="mt-2 space-y-1 text-sm">
                                        {selected.versions.map((v) => (
                                            <li key={v.number} className="flex items-center gap-3">
                                                <span className="font-bold">v{v.number}</span><span className="text-lumora-muted">{v.at.slice(0, 16)} · {v.by}</span>
                                                {canEdit && v.number !== selected.version && <button type="button" className="font-bold underline" onClick={() => router.post(`/hq/discovery/${selected.uuid}/rollback/${v.number}`, {}, { preserveScroll: true })}>Go back to this</button>}
                                            </li>
                                        ))}
                                    </ul>
                                </Card>
                            </>
                        )}
                        {!creating && !selected && <Card><p className="text-lumora-muted">Choose an activity to see its checks, preview and edit it.</p></Card>}
                    </div>
                </div>
                <Card>
                    <h2 className="font-display text-xl font-extrabold">Image library</h2>
                    <p className="text-sm text-lumora-muted">Tagged by world, setting and the people shown, so the library stays balanced. Withdrawing a picture puts the built-in illustration back.</p>
                    {images.length === 0 ? <p className="mt-3 text-lumora-muted">No pictures yet.</p> : (
                        <ul className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                            {images.map((img) => (
                                <li key={img.uuid} className="rounded-xl border border-lumora-line p-2 text-xs">
                                    {img.url ? <img src={img.url} alt="" className="aspect-square w-full rounded-lg object-cover" loading="lazy" /> : <div className="aspect-square rounded-lg bg-lumora-canvas" />}
                                    <p className="mt-1"><span className={`rounded-full px-2 py-0.5 font-bold ${tone(img.status === 'active' ? 'published' : img.status)}`}>{img.status}</span></p>
                                    <p className="mt-1 text-lumora-muted">{[img.tags.world, img.tags.setting, img.tags.skin, img.tags.gender, img.tags.disability].filter(Boolean).join(' · ')}</p>
                                    {canEdit && img.status === 'active' && <button type="button" className="mt-1 font-bold underline" onClick={() => router.post(`/hq/discovery/images/${img.uuid}/withdraw`, {}, { preserveScroll: true })}>Withdraw</button>}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </HqLayout>
    );
}

function ChecksView({ checks }: { checks: Checks }) {
    if (!checks) return <p className="mt-2 text-sm text-lumora-muted">No automatic checks (built-in or written in HQ).</p>;
    const review = (checks.review ?? {}) as { pass?: boolean; scores?: Record<string, number>; mismatched?: string[]; problems?: string[]; model?: string };
    const moderation = (checks.moderation ?? {}) as { pass?: boolean; method?: string };
    const shape = (checks.shape ?? []) as string[];
    return (
        <div className="mt-3 space-y-1 text-sm">
            {shape.length > 0 && <p className="text-[#B42318]">Didn’t fit the format: {shape.join('; ')}</p>}
            {checks.moderation !== undefined && <p>Moderation: <b>{moderation.pass ? 'passed' : 'flagged'}</b> ({moderation.method})</p>}
            {checks.review !== undefined && (
                <>
                    <p>Second review: <b>{review.pass ? 'passed' : 'not passed'}</b> {review.model ? `(${review.model})` : ''} {review.scores && Object.entries(review.scores).map(([k, v]) => `${k.replace('_', ' ')} ${v}/5`).join(' · ')}</p>
                    {(review.mismatched ?? []).length > 0 && <p className="text-[#B42318]">Answers whose area didn’t fit: {(review.mismatched ?? []).join('; ')}</p>}
                    {(review.problems ?? []).length > 0 && <p className="text-lumora-muted">Notes: {(review.problems ?? []).join('; ')}</p>}
                </>
            )}
        </div>
    );
}

function Editor({ initial, areas, canEdit, onSave }: { initial: Body; areas: Props['areas']; canEdit: boolean; onSave: (b: Body) => void }) {
    const [b, setB] = useState<Body>(initial);
    const [lang, setLang] = useState<'en' | 'zu'>('en');
    const [preview, setPreview] = useState(false);
    useEffect(() => setB(initial), [initial]);
    const setItem = (i: number, item: Item) => setB({ ...b, items: b.items.map((x, k) => (k === i ? item : x)) });
    const setOption = (i: number, j: number, o: Option) => setItem(i, { ...b.items[i], options: b.items[i].options.map((x, k) => (k === j ? o : x)) });
    const ro = !canEdit;
    return (
        <Card>
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="font-display text-lg font-extrabold">{preview ? 'Preview as a learner' : 'Edit'}</h2>
                <div className="ml-auto flex gap-2">
                    <Button variant="ghost" onClick={() => setLang(lang === 'en' ? 'zu' : 'en')}>{lang === 'en' ? 'English' : 'isiZulu'}</Button>
                    <Button variant="ghost" onClick={() => setPreview(!preview)}>{preview ? 'Back to edit' : 'Preview'}</Button>
                    {canEdit && !preview && <Button onClick={() => onSave(b)}>Save</Button>}
                </div>
            </div>
            {preview ? <Preview body={b} lang={lang} /> : (
                <div className="mt-3 space-y-4">
                    <div className="grid gap-3 sm:grid-cols-4">
                        <Field label="Type"><Select value={b.kind} disabled={ro} onChange={(e) => setB({ ...b, kind: e.target.value })}>{Object.entries(KINDS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                        <Field label="Setting"><Select value={b.setting ?? ''} disabled={ro} onChange={(e) => setB({ ...b, setting: e.target.value || null })}>{SETTINGS.map((s) => <option key={s} value={s}>{s}</option>)}</Select></Field>
                        <Field label="Focus area"><Select value={b.focus ?? ''} disabled={ro} onChange={(e) => setB({ ...b, focus: e.target.value || null })}><option value="">None</option>{areas.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</Select></Field>
                        <Field label="Minutes"><TextInput type="number" min={1} max={15} value={b.minutes} disabled={ro} onChange={(e) => setB({ ...b, minutes: Number(e.target.value) })} /></Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={`Title (${lang})`}><TextInput value={b.title[lang]} disabled={ro} onChange={(e) => setB({ ...b, title: { ...b.title, [lang]: e.target.value } })} /></Field>
                        <Field label={`Intro (${lang})`}><TextInput value={b.intro[lang]} disabled={ro} onChange={(e) => setB({ ...b, intro: { ...b.intro, [lang]: e.target.value } })} /></Field>
                    </div>
                    {b.items.map((item, i) => (
                        <div key={i} className="rounded-2xl border border-lumora-line p-3">
                            <div className="flex flex-wrap items-end gap-2">
                                <span className="font-bold">Item {i + 1}</span>
                                <div className="w-60"><Select aria-label="Item kind" value={item.kind} disabled={ro} onChange={(e) => setItem(i, retype(item, e.target.value as Item['kind']))}>
                                    <option value="choice">Choice (interests)</option><option value="ability">Puzzle (one right answer)</option>
                                    <option value="sort">Play task: sort into groups</option><option value="order">Play task: put in order</option>
                                </Select></div>
                                <div className="min-w-[16rem] flex-1"><TextInput aria-label={`Question ${i + 1} (${lang})`} placeholder="Question" value={item.prompt[lang]} disabled={ro} onChange={(e) => setItem(i, { ...item, prompt: { ...item.prompt, [lang]: e.target.value } })} /></div>
                                {canEdit && b.items.length > 3 && <button type="button" className="text-sm font-bold underline" onClick={() => setB({ ...b, items: b.items.filter((_, k) => k !== i) })}>Remove</button>}
                            </div>
                            {(item.kind === 'sort' || item.kind === 'order') && (
                                <div className="mt-2 space-y-2 rounded-xl bg-lumora-canvas p-2 text-sm">
                                    <p className="font-bold">{item.kind === 'sort' ? 'Groups (2–3). Put each thing in its group below.' : 'Put the things in the right order. Learners see them shuffled.'}</p>
                                    {item.kind === 'sort' && (
                                        <div className="flex flex-wrap gap-2">
                                            {(item.groups ?? []).map((g, k) => (
                                                <span key={k} className="flex items-center gap-1">
                                                    <TextInput aria-label={`Group ${k + 1} (${lang})`} value={g[lang]} disabled={ro} className="w-40"
                                                        onChange={(e) => setItem(i, { ...item, groups: (item.groups ?? []).map((x, m) => (m === k ? { ...x, [lang]: e.target.value } : x)) })} />
                                                    {canEdit && (item.groups ?? []).length > 2 && <button type="button" aria-label="Remove group" onClick={() => setItem(i, { ...item, groups: (item.groups ?? []).filter((_, m) => m !== k), options: item.options.map((o) => ({ ...o, group: o.group === k ? 0 : o.group != null && o.group > k ? o.group - 1 : o.group })) })}>×</button>}
                                                </span>
                                            ))}
                                            {canEdit && (item.groups ?? []).length < 3 && <button type="button" className="font-bold underline" onClick={() => setItem(i, { ...item, groups: [...(item.groups ?? []), { en: '', zu: '' }] })}>Add a group</button>}
                                        </div>
                                    )}
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-bold">Shows</span>
                                        {(item.signals ?? []).map((sg, k) => (
                                            <span key={k} className="flex items-center gap-1 rounded-xl bg-white px-2 py-1">
                                                <Select aria-label="Task area" value={sg.area} disabled={ro} onChange={(e) => setItem(i, { ...item, signals: (item.signals ?? []).map((x, m) => (m === k ? { ...x, area: e.target.value } : x)) })}>
                                                    {areas.map((a) => <option key={a.key} value={a.key}>{a.icon} {a.name}</option>)}
                                                </Select>
                                                <input aria-label="Task signal strength" type="number" step={0.1} min={0} max={1} value={sg.value} disabled={ro} className="w-16 rounded-lg border border-lumora-line px-1"
                                                    onChange={(e) => setItem(i, { ...item, signals: (item.signals ?? []).map((x, m) => (m === k ? { ...x, value: Number(e.target.value) } : x)) })} />
                                                {canEdit && (item.signals ?? []).length > 1 && <button type="button" aria-label="Remove signal" onClick={() => setItem(i, { ...item, signals: (item.signals ?? []).filter((_, m) => m !== k) })}>×</button>}
                                            </span>
                                        ))}
                                        {canEdit && (item.signals ?? []).length < 2 && <button type="button" className="font-bold underline" onClick={() => setItem(i, { ...item, signals: [...(item.signals ?? []), { area: areas[0]?.key ?? 'thinking', kind: 'ability', value: 0.8 }] })}>Add a strength</button>}
                                    </div>
                                </div>
                            )}
                            <ul className="mt-2 space-y-2">
                                {item.options.map((o, j) => (
                                    <li key={j} className="flex flex-wrap items-center gap-2">
                                        <input aria-label="Built-in illustration (emoji)" className="h-12 w-14 shrink-0 rounded-xl border border-lumora-line text-center text-xl" value={o.icon ?? ''} disabled={ro} onChange={(e) => setOption(i, j, { ...o, icon: e.target.value || null })} />
                                        <div className="min-w-[12rem] flex-1"><TextInput aria-label={`Answer ${j + 1} (${lang})`} value={o.label[lang]} disabled={ro} onChange={(e) => setOption(i, j, { ...o, label: { ...o.label, [lang]: e.target.value } })} /></div>
                                        {item.kind === 'sort' && (
                                            <Select aria-label="Group" value={String(o.group ?? 0)} disabled={ro} onChange={(e) => setOption(i, j, { ...o, group: Number(e.target.value) })}>
                                                {(item.groups ?? []).map((g, k) => <option key={k} value={k}>{g[lang] || `Group ${k + 1}`}</option>)}
                                            </Select>
                                        )}
                                        {item.kind === 'order' && (
                                            <span className="flex gap-1 text-sm font-bold">
                                                <span>{j + 1}.</span>
                                                {canEdit && j > 0 && <button type="button" aria-label="Move up" onClick={() => setItem(i, { ...item, options: move(item.options, j, j - 1) })}>↑</button>}
                                                {canEdit && j < item.options.length - 1 && <button type="button" aria-label="Move down" onClick={() => setItem(i, { ...item, options: move(item.options, j, j + 1) })}>↓</button>}
                                            </span>
                                        )}
                                        {(item.kind === 'choice' || item.kind === 'ability') && o.signals.map((s, k) => (
                                            <span key={k} className="flex items-center gap-1 rounded-xl bg-lumora-canvas px-2 py-1">
                                                <Select aria-label="Area" value={s.area} disabled={ro} onChange={(e) => setOption(i, j, { ...o, signals: o.signals.map((x, m) => (m === k ? { ...x, area: e.target.value } : x)) })}>
                                                    {areas.map((a) => <option key={a.key} value={a.key}>{a.icon}</option>)}
                                                </Select>
                                                <input aria-label="Strength of signal" type="number" step={0.1} min={-1} max={1} value={s.value} disabled={ro} className="w-16 rounded-lg border border-lumora-line px-1"
                                                    onChange={(e) => setOption(i, j, { ...o, signals: o.signals.map((x, m) => (m === k ? { ...x, value: Number(e.target.value), kind: item.kind === 'ability' ? 'ability' : 'interest' } : x)) })} />
                                            </span>
                                        ))}
                                        {item.kind === 'ability' && (
                                            <label className="flex items-center gap-1 text-sm font-bold"><input type="radio" name={`correct-${i}`} checked={o.correct} disabled={ro}
                                                onChange={() => setItem(i, { ...item, options: item.options.map((x, m) => ({ ...x, correct: m === j })) })} /> Right</label>
                                        )}
                                        {canEdit && item.options.length > 2 && <button type="button" className="text-sm underline" onClick={() => setItem(i, { ...item, options: item.options.filter((_, m) => m !== j) })}>×</button>}
                                    </li>
                                ))}
                            </ul>
                            {canEdit && item.options.length < (item.kind === 'sort' || item.kind === 'order' ? 6 : 4) && <button type="button" className="mt-2 text-sm font-bold underline" onClick={() => setItem(i, { ...item, options: [...item.options, blankOption(areas[0]?.key ?? 'thinking')] })}>Add an answer</button>}
                        </div>
                    ))}
                    {canEdit && b.items.length < 8 && <Button variant="ghost" onClick={() => setB({ ...b, items: [...b.items, { kind: 'choice', prompt: { en: '', zu: '' }, difficulty: null, options: [blankOption(areas[0]?.key ?? 'thinking'), blankOption(areas[0]?.key ?? 'thinking')] }] })}>Add an item</Button>}
                </div>
            )}
        </Card>
    );
}

function Preview({ body, lang }: { body: Body; lang: 'en' | 'zu' }) {
    const [i, setI] = useState(0);
    const item = body.items[i];
    return (
        <div className="mt-3 rounded-3xl bg-[#FFF4EE] p-5">
            <p className="text-sm font-bold text-lumora-muted">{body.title[lang]} · {i + 1} of {body.items.length}</p>
            <p className="mt-2 font-display text-2xl font-extrabold">{item?.prompt[lang]}</p>
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                {item?.options.map((o, j) => (
                    <button key={j} type="button" onClick={() => setI(Math.min(i + 1, body.items.length - 1))} className="flex min-h-16 items-center gap-3 rounded-2xl bg-white p-4 text-left font-bold shadow-sm">
                        {o.icon && <span aria-hidden className="text-3xl">{o.icon}</span>}{o.label[lang]}
                    </button>
                ))}
            </div>
            <div className="mt-4 flex gap-2">
                <Button variant="ghost" disabled={i === 0} onClick={() => setI(i - 1)}>Back</Button>
                <Button variant="ghost" disabled={i === body.items.length - 1} onClick={() => setI(i + 1)}>Next</Button>
            </div>
        </div>
    );
}

export type { Body as DiscoveryBody };
