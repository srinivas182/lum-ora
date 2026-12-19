import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

type T = { en: string; zu: string };
type Path = { route: string; nqf: number; description: T; duration: string | null };
interface Row { slug: string; title: string; ofo_code: string | null; status: string; demand: string | null; source_type: string; helper_icon: string | null; checked_at: string | null; nqf: string | null; problems: string[] }
interface Selected {
    slug: string; ofo_code: string | null; demand: string | null; status: string; source_type: string; helper_icon: string | null;
    name: Partial<T>; about: T | null; day: T | null; skills: { en: string[]; zu: string[] } | null; little: (T & { name?: T }) | null;
    nqf_min: number | null; nqf_max: number | null; sources: { label: string; url: string }[]; checked_at: string | null; checks: Record<string, unknown> | null;
    areas: Record<string, number>; subjects: Record<string, string>; paths: { route: string; nqf: number; description: Partial<T>; duration: string | null }[];
    videos: Record<string, Video>;
}
interface Video { world: string; status: string; script: Partial<T>; checks: { review?: { pass?: boolean; problems?: string[] }; problems?: string[]; words?: number } | null; error: string | null; attempts: number; avatar: string | null; url: string | null; poster: string | null }
interface Studio { presenter: boolean; remaining: number; ready: number; scripted: number }
interface Props {
    canEdit: boolean; ai: boolean;
    filters: { status: string; area: string; q: string; helpers: boolean };
    careers: Row[]; selected: Selected | null;
    areas: { key: string; icon: string; name: string }[];
    subjects: { id: number; name: string }[];
    balance: { areas: Record<string, number>; nqf: [string, number][]; routes: Record<string, number>; published: number; total: number };
    videoStudio: Studio;
}

const ROUTES: Record<string, string> = { university: 'University', uot: 'University of technology', tvet: 'TVET college', learnership: 'Learnership', apprenticeship: 'Apprenticeship', short_course: 'Short course' };
const tone = (s: string) => (s === 'published' ? 'bg-emerald-100 text-emerald-800' : s === 'withdrawn' ? 'bg-slate-200 text-slate-700' : 'bg-amber-100 text-amber-800');
const t = (v: Partial<T> | null | undefined): T => ({ en: v?.en ?? '', zu: v?.zu ?? '' });

/** HQ → Careers (Sprint 8B): the career library, balance check and editor. */
export default function Careers({ canEdit, ai, filters, careers, selected, areas, subjects, balance, videoStudio }: Props) {
    const [q, setQ] = useState(filters.q);
    const go = (patch: Record<string, string | null>) => {
        const next: Record<string, string> = {};
        const merged = { status: filters.status, area: filters.area, q, helpers: filters.helpers ? '1' : '', ...patch };
        Object.entries(merged).forEach(([k, v]) => { if (v) next[k] = v; });
        router.get('/hq/careers', next, { preserveScroll: true });
    };
    const total = Math.max(1, balance.published);
    return (
        <HqLayout title="Careers">
            <div className="max-w-7xl space-y-5">
                {!ai && <Alert tone="warning">No AI provider is connected, so careers aren’t being written yet. They stay as drafts and are hidden from learners. Connect one in Integrations.</Alert>}
                <p className="text-sm text-lumora-muted">
                    {balance.total} careers: the DHET National List of Occupations in High Demand 2024 (OFO 2021 codes) plus well-known careers that aren’t on it.
                    Each is written and fact-checked automatically every night until it passes, then checked again every year. {balance.published} published.
                </p>

                <Card>
                    <h2 className="mb-3 font-display text-lg font-extrabold">Balance (published)</h2>
                    <div className="grid gap-4 md:grid-cols-3">
                        <div>
                            <p className="mb-1 text-xs font-bold uppercase text-lumora-muted">Strong in area</p>
                            {areas.map((a) => {
                                const n = balance.areas[a.key] ?? 0;
                                return (
                                    <div key={a.key} className="flex items-center gap-2 text-sm">
                                        <span className="w-44 truncate">{a.icon} {a.name}</span>
                                        <span className="h-2 flex-1 rounded bg-slate-100"><span className="block h-2 rounded bg-lumora-charcoal" style={{ width: `${Math.min(100, (n / total) * 100)}%` }} /></span>
                                        <span className="w-8 text-right tabular-nums">{n}</span>
                                    </div>
                                );
                            })}
                        </div>
                        <div>
                            <p className="mb-1 text-xs font-bold uppercase text-lumora-muted">Lowest NQF level to start</p>
                            {balance.nqf.map(([k, n]) => <p key={k} className="flex justify-between text-sm"><span>NQF {k}</span><span className="tabular-nums">{n}</span></p>)}
                        </div>
                        <div>
                            <p className="mb-1 text-xs font-bold uppercase text-lumora-muted">Routes</p>
                            {Object.entries(ROUTES).map(([k, label]) => <p key={k} className="flex justify-between text-sm"><span>{label}</span><span className="tabular-nums">{balance.routes[k] ?? 0}</span></p>)}
                        </div>
                    </div>
                </Card>

                <div className="flex flex-wrap items-end gap-2">
                    <Field label="Search" htmlFor="career-q"><TextInput id="career-q" value={q} placeholder="Title or OFO code" onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') go({ q }); }} /></Field>
                    <Field label="Status" htmlFor="career-status">
                        <Select id="career-status" value={filters.status} onChange={(e) => go({ status: e.target.value })}>
                            <option value="">All</option><option value="published">Published</option><option value="draft">Draft</option><option value="withdrawn">Withdrawn</option>
                        </Select>
                    </Field>
                    <Field label="Area" htmlFor="career-area">
                        <Select id="career-area" value={filters.area} onChange={(e) => go({ area: e.target.value })}>
                            <option value="">All areas</option>
                            {areas.map((a) => <option key={a.key} value={a.key}>{a.icon} {a.name}</option>)}
                        </Select>
                    </Field>
                    <label className="mb-2 flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" checked={filters.helpers} onChange={(e) => go({ helpers: e.target.checked ? '1' : '' })} /> People who help us (ages 1–7)
                    </label>
                </div>

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
                    <Card className="max-h-[75vh] overflow-auto p-0">
                        <ul className="divide-y">
                            {careers.map((c) => (
                                <li key={c.slug}>
                                    <Link href={`/hq/careers?${new URLSearchParams({ ...(filters.status ? { status: filters.status } : {}), ...(filters.area ? { area: filters.area } : {}), ...(filters.q ? { q: filters.q } : {}), career: c.slug })}`} preserveScroll
                                        className={`block px-4 py-3 hover:bg-slate-50 ${selected?.slug === c.slug ? 'bg-amber-50' : ''}`}>
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-bold">{c.helper_icon && <span aria-hidden className="mr-1">{c.helper_icon}</span>}{c.title}</span>
                                            <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${tone(c.status)}`}>{c.status}</span>
                                        </div>
                                        <p className="text-xs text-lumora-muted">
                                            {c.ofo_code ? `OFO ${c.ofo_code}` : 'No OFO code'}{c.demand === 'high' ? ' · high demand' : ''}{c.nqf ? ` · NQF ${c.nqf}` : ''}{c.checked_at ? ` · checked ${c.checked_at}` : ''}{c.source_type === 'hq' ? ' · edited in HQ' : ''}
                                        </p>
                                        {c.problems.length > 0 && <p className="mt-1 text-xs text-red-700">{c.problems.join(' · ')}</p>}
                                    </Link>
                                </li>
                            ))}
                            {careers.length === 0 && <li className="px-4 py-6 text-sm text-lumora-muted">No careers match.</li>}
                        </ul>
                    </Card>
                    {selected ? <div className="space-y-5"><Editor key={selected.slug} career={selected} canEdit={canEdit} ai={ai} areas={areas} subjects={subjects} /><VideoStudio career={selected} canEdit={canEdit} ai={ai} studio={videoStudio} /></div> : <Card><p className="text-sm text-lumora-muted">Choose a career to see and edit it.</p></Card>}
                </div>
            </div>
        </HqLayout>
    );
}

function Pair({ label, value, onChange, long = false, disabled }: { label: string; value: T; onChange: (v: T) => void; long?: boolean; disabled: boolean }) {
    const Input = long ? 'textarea' : 'input';
    return (
        <div className="grid gap-2 md:grid-cols-2">
            {(['en', 'zu'] as const).map((l) => (
                <Field key={l} label={`${label} (${l === 'en' ? 'English' : 'isiZulu'})`} htmlFor={`${label}-${l}`}>
                    <Input id={`${label}-${l}`} disabled={disabled} value={value[l]} rows={long ? 3 : undefined} onChange={(e: { target: { value: string } }) => onChange({ ...value, [l]: e.target.value })}
                        className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                </Field>
            ))}
        </div>
    );
}

function Editor({ career, canEdit, ai, areas, subjects }: { career: Selected; canEdit: boolean; ai: boolean; areas: Props['areas']; subjects: Props['subjects'] }) {
    const [name, setName] = useState(t(career.name));
    const [about, setAbout] = useState(t(career.about));
    const [day, setDay] = useState(t(career.day));
    const [skills, setSkills] = useState<T>({ en: (career.skills?.en ?? []).join('\n'), zu: (career.skills?.zu ?? []).join('\n') });
    const [icon, setIcon] = useState(career.helper_icon ?? '');
    const [weights, setWeights] = useState<Record<string, number>>(career.areas);
    const [subs, setSubs] = useState<Record<string, string>>(career.subjects);
    const [paths, setPaths] = useState<Path[]>(career.paths.map((p) => ({ ...p, description: t(p.description) })));
    const [sources, setSources] = useState(career.sources);
    const [errors, setErrors] = useState<Record<string, string>>({});
    useEffect(() => setErrors({}), [career.slug]);
    const review = (career.checks?.review ?? null) as { pass?: boolean; problems?: string[]; model?: string } | null;

    const save = () => router.put(`/hq/careers/${career.slug}`, {
        name, about, day, helper_icon: icon || null, areas: weights, subjects: subs, paths, sources,
        skills: { en: skills.en.split('\n').map((s) => s.trim()).filter(Boolean), zu: skills.zu.split('\n').map((s) => s.trim()).filter(Boolean) },
    }, { preserveScroll: true, onError: setErrors });

    return (
        <Card className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 className="font-display text-xl font-extrabold">{career.name.en}</h2>
                    <p className="text-xs text-lumora-muted">{career.ofo_code ? `OFO 2021: ${career.ofo_code}` : 'No OFO code yet'} · {career.status} · {career.checked_at ? `last checked ${career.checked_at}` : 'not checked yet'}</p>
                </div>
                {canEdit && (
                    <div className="flex flex-wrap gap-2">
                        <Button variant="ghost" disabled={!ai} onClick={() => router.post(`/hq/careers/${career.slug}/write`, {}, { preserveScroll: true })}>Write and check now</Button>
                        {career.status === 'withdrawn'
                            ? <Button variant="ghost" disabled={!career.about} onClick={() => router.post(`/hq/careers/${career.slug}/status`, { status: 'published' }, { preserveScroll: true })}>Publish</Button>
                            : <Button variant="ghost" onClick={() => router.post(`/hq/careers/${career.slug}/status`, { status: 'withdrawn' }, { preserveScroll: true })}>Withdraw</Button>}
                    </div>
                )}
            </div>
            {review && (
                <Alert tone={review.pass ? 'success' : 'warning'}>
                    {review.pass ? `Fact-check passed${review.model ? ` (${review.model})` : ''}.` : `Fact-check problems: ${(review.problems ?? []).join(' · ') || 'see checks'}`}
                </Alert>
            )}
            {Object.keys(errors).length > 0 && <Alert tone="error">{Object.values(errors)[0]}</Alert>}
            <Pair label="Name" value={name} onChange={setName} disabled={!canEdit} />
            <Pair label="About" value={about} onChange={setAbout} long disabled={!canEdit} />
            <Pair label="A day in this job" value={day} onChange={setDay} long disabled={!canEdit} />
            <Pair label="Skills, one per line" value={skills} onChange={setSkills} long disabled={!canEdit} />
            {career.little && <p className="rounded-xl bg-amber-50 p-3 text-sm"><b>For ages 1–7{career.little.name ? ` (“${career.little.name.en}” / “${career.little.name.zu}”)` : ''}:</b> {career.little.en} <span className="text-lumora-muted">/ {career.little.zu}</span></p>}
            <Field label="People who help us icon (ages 1–7; empty = not shown to little ones)" htmlFor="helper-icon"><TextInput id="helper-icon" disabled={!canEdit} value={icon} onChange={(e) => setIcon(e.target.value)} className="w-24" /></Field>

            <div>
                <p className="mb-1 text-sm font-bold">Strength areas (how central, 0–1)</p>
                <div className="grid grid-cols-2 gap-2 md:grid-cols-3">
                    {areas.map((a) => (
                        <label key={a.key} className="flex items-center gap-2 text-sm">
                            <span className="w-24">{a.icon} {a.name}</span>
                            <input type="number" min={0} max={1} step={0.1} disabled={!canEdit} value={weights[a.key] ?? 0} className="w-20 rounded-lg border px-2 py-1"
                                onChange={(e) => setWeights({ ...weights, [a.key]: Number(e.target.value) })} />
                        </label>
                    ))}
                </div>
            </div>

            <div>
                <p className="mb-1 text-sm font-bold">School subjects</p>
                <div className="flex flex-wrap gap-2">
                    {Object.entries(subs).map(([id, need]) => (
                        <span key={id} className="flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-sm">
                            {subjects.find((s) => String(s.id) === id)?.name ?? id}
                            <Select aria-label="Need" disabled={!canEdit} value={need} onChange={(e) => setSubs({ ...subs, [id]: e.target.value })}><option value="required">required</option><option value="helpful">helpful</option></Select>
                            {canEdit && <button type="button" aria-label="Remove subject" onClick={() => { const n = { ...subs }; delete n[id]; setSubs(n); }}>×</button>}
                        </span>
                    ))}
                    {canEdit && (
                        <Select aria-label="Add subject" value="" onChange={(e) => e.target.value && setSubs({ ...subs, [e.target.value]: 'helpful' })}>
                            <option value="">+ Add subject</option>
                            {subjects.filter((s) => !(String(s.id) in subs)).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </Select>
                    )}
                </div>
            </div>

            <div className="space-y-2">
                <p className="text-sm font-bold">Typical study routes</p>
                {paths.map((p, i) => (
                    <div key={i} className="space-y-2 rounded-xl border p-3">
                        <div className="flex flex-wrap gap-2">
                            <Select aria-label="Route" disabled={!canEdit} value={p.route} onChange={(e) => setPaths(paths.map((x, j) => (j === i ? { ...x, route: e.target.value } : x)))}>
                                {Object.entries(ROUTES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                            </Select>
                            <label className="flex items-center gap-1 text-sm">NQF <input type="number" min={1} max={10} disabled={!canEdit} value={p.nqf} className="w-16 rounded-lg border px-2 py-1" onChange={(e) => setPaths(paths.map((x, j) => (j === i ? { ...x, nqf: Number(e.target.value) } : x)))} /></label>
                            <TextInput aria-label="Duration" placeholder="Duration" disabled={!canEdit} value={p.duration ?? ''} onChange={(e) => setPaths(paths.map((x, j) => (j === i ? { ...x, duration: e.target.value } : x)))} className="w-32" />
                            {canEdit && paths.length > 1 && <Button variant="ghost" onClick={() => setPaths(paths.filter((_, j) => j !== i))}>Remove</Button>}
                        </div>
                        <Pair label={`Route ${i + 1}`} value={p.description} disabled={!canEdit} onChange={(v) => setPaths(paths.map((x, j) => (j === i ? { ...x, description: v } : x)))} />
                    </div>
                ))}
                {canEdit && paths.length < 4 && <Button variant="ghost" onClick={() => setPaths([...paths, { route: 'tvet', nqf: 4, description: { en: '', zu: '' }, duration: null }])}>Add route</Button>}
            </div>

            <div className="space-y-2">
                <p className="text-sm font-bold">Sources</p>
                {sources.map((s, i) => (
                    <div key={i} className="flex gap-2">
                        <TextInput aria-label="Source" disabled={!canEdit} value={s.label} onChange={(e) => setSources(sources.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)))} className="flex-1" />
                        <TextInput aria-label="Link" disabled={!canEdit} value={s.url} placeholder="https://" onChange={(e) => setSources(sources.map((x, j) => (j === i ? { ...x, url: e.target.value } : x)))} className="flex-1" />
                    </div>
                ))}
                {canEdit && <Button variant="ghost" onClick={() => setSources([...sources, { label: '', url: '' }])}>Add source</Button>}
            </div>

            {canEdit && <Button onClick={save}>Save and publish</Button>}
            <p className="text-xs text-lumora-muted">Saving marks the career as edited in HQ: the yearly automatic rewrite leaves it alone.</p>
        </Card>
    );
}

const FORMATS: Record<string, string> = { rising: '8–13 · about 60 seconds', future: '14–18 · about 90 seconds' };
const VTONE: Record<string, string> = { ready: 'bg-emerald-100 text-emerald-800', rendering: 'bg-sky-100 text-sky-800', scripted: 'bg-amber-100 text-amber-800', rejected: 'bg-red-100 text-red-800', failed: 'bg-red-100 text-red-800' };

/** HQ → Careers → Career Video Studio (Sprint 8D): scripts per age, checks, and the AI presenter video. */
function VideoStudio({ career, canEdit, ai, studio }: { career: Selected; canEdit: boolean; ai: boolean; studio: Studio }) {
    return (
        <Card className="space-y-4">
            <div>
                <h2 className="font-display text-lg font-extrabold">Career Video Studio</h2>
                <p className="text-sm text-lumora-muted">
                    Scripts are written and checked automatically (moderation, then a second model against this record). Videos are made by the AI presenter, labelled “Made with AI”, and reused by every learner.
                    {' '}{studio.presenter ? `${studio.remaining} more video(s) can be made this month.` : 'No presenter is connected (HQ → Integrations → AI presenter videos): learners get the script with read-aloud.'}
                    {' '}{studio.ready} ready, {studio.scripted} waiting.
                </p>
            </div>
            {career.status !== 'published' && <Alert tone="info">Videos start once the career is published.</Alert>}
            {Object.entries(FORMATS).map(([world, label]) => {
                const v = career.videos[world];
                const problems = v?.checks?.review?.problems?.length ? v.checks.review.problems : (v?.checks?.problems ?? []);
                return (
                    <div key={world} className="space-y-2 rounded-2xl border border-lumora-line p-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="font-bold">{label}</p>
                            {v && <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${VTONE[v.status] ?? 'bg-slate-100'}`}>{v.status}{v.attempts > 0 && v.status === 'rejected' ? ` · try ${v.attempts} of 3` : ''}</span>}
                        </div>
                        {v?.url && <video controls preload="none" poster={v.poster ?? undefined} src={v.url} className="w-full rounded-xl bg-black" aria-label={`${career.name.en} video, ${label}`} />}
                        {v && v.script.en && (
                            <details>
                                <summary className="cursor-pointer text-sm font-bold">Script{v.checks?.words ? ` (${v.checks.words} words)` : ''}</summary>
                                <p className="mt-2 whitespace-pre-line text-sm">{v.script.en}</p>
                                <p className="mt-2 whitespace-pre-line text-sm text-lumora-muted">{v.script.zu}</p>
                            </details>
                        )}
                        {problems.length > 0 && <p className="text-sm text-red-700">{problems.join(' · ')}</p>}
                        {v?.error && <p className="text-sm text-red-700">{v.error}</p>}
                        {canEdit && career.status === 'published' && (
                            <div className="flex flex-wrap gap-2">
                                <Button variant="ghost" disabled={!ai} onClick={() => router.post(`/hq/careers/${career.slug}/videos/${world}/script`, {}, { preserveScroll: true })}>{v ? 'Write the script again' : 'Write the script now'}</Button>
                                {v?.status === 'scripted' && <Button disabled={!studio.presenter || studio.remaining <= 0} onClick={() => router.post(`/hq/careers/${career.slug}/videos/${world}/render`, {}, { preserveScroll: true })}>Make the video now</Button>}
                            </div>
                        )}
                    </div>
                );
            })}
        </Card>
    );
}
