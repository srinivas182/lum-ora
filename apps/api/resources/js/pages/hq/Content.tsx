import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { forLearner, mark, type LearnerQuestion, type Mark, type QuestionBody } from '@lumora/core';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { QuestionView } from '../../components/questions';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

interface Opt { id?: number; code: string; name: string }
interface Coverage { explanation: number; worked_example: number; practice: Record<string, number>; draft: number; withdrawn: number }
interface TopicRow {
    uuid: string; id: number; term: number; title: string; coverage: Coverage;
    job: { status: string; published: number; failed: number; note: string | null; at: string } | null;
}
interface Check { check: string; result: 'pass' | 'fail'; details: Record<string, unknown> | null }
interface Item {
    uuid: string; type: 'explanation' | 'worked_example' | 'practice_item'; difficulty: number | null; status: string; reports: number; source: string;
    interaction: string | null; skills: string[]; bloom: string | null;
    published_version: number | null; body: Record<string, unknown> | null; checks: Check[];
    versions: { id: number; number: number; model: string | null; by_human: boolean; at: string }[];
}
interface Blueprint { id: number; topic: boolean; kind: 'check' | 'test'; bands: { easy: number; medium: number; hard: number }; minutes: number; calculator: boolean; pass_percent: number }
interface Props {
    blueprints: Blueprint[];
    grades: Opt[]; grade: Opt; subjects: Opt[]; subject: Opt | null; language: string; languages: Opt[]; target: number;
    budget: { spent: number; limit: number }; aiReady: boolean; topics: TopicRow[];
    glossary: { id: number; term: string; translation: string; source: string; status: string; reports: number }[]; keepEnglishTerms: boolean;
    selected: { uuid: string; title: string; items: Item[] } | null;
}

const statusTone: Record<string, 'green' | 'yellow' | 'grey' | 'red' | 'dark'> = { published: 'green', checking: 'yellow', draft: 'grey', withdrawn: 'red', queued: 'yellow', running: 'yellow', done: 'green', paused: 'red', failed: 'red' };
const typeLabel = { explanation: 'Explanation', worked_example: 'Worked example', practice_item: 'Question' };

/**
 * HQ → Content: coverage of every live topic, the month's AI spend, bulk
 * generation and each item's versions, checks and reports. Items publish
 * themselves when every automatic check passes (S3-9).
 */
export default function Content(props: Props) {
    const { grades, grade, subjects, subject, language, languages, target, budget, aiReady, topics, selected, blueprints } = props;
    const [filter, setFilter] = useState({ type: '', difficulty: '', skill: '', status: '' });
    const shownItems = (selected?.items ?? []).filter((i) =>
        (!filter.type || (filter.type === 'teaching' ? i.type !== 'practice_item' : i.interaction === filter.type))
        && (!filter.difficulty || String(i.difficulty) === filter.difficulty)
        && (!filter.skill || i.skills.includes(filter.skill))
        && (!filter.status || i.status === filter.status));
    const skills = [...new Set((selected?.items ?? []).flatMap((i) => i.skills))].sort();
    const go = (params: Record<string, string>) => router.get('/hq/content', { grade: grade.code, subject: subject?.code ?? '', language, ...params }, { preserveScroll: true, preserveState: true });
    const perLevel = Math.ceil(target / 5);
    const pct = budget.limit > 0 ? Math.min(100, Math.round((budget.spent / budget.limit) * 100)) : 100;

    return (
        <HqLayout title="Content">
            <div className="mb-5 grid gap-4 lg:grid-cols-[1fr_320px]">
                <div className="flex flex-wrap items-end gap-3">
                    <Field label="Grade" htmlFor="grade"><Select id="grade" value={grade.code} onChange={(e) => router.get('/hq/content', { grade: e.target.value, language })}>{grades.map((g) => <option key={g.code} value={g.code}>{g.name}</option>)}</Select></Field>
                    <Field label="Subject" htmlFor="subject"><Select id="subject" value={subject?.code ?? ''} onChange={(e) => go({ subject: e.target.value })}>{subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}</Select></Field>
                    <Field label="Language" htmlFor="language"><Select id="language" value={language} onChange={(e) => go({ language: e.target.value })}>{languages.map((l) => <option key={l.code} value={l.code}>{l.name}</option>)}</Select></Field>
                    {subject && aiReady && topics.length > 0 && (
                        <Button onClick={() => router.post('/hq/content/fill-subject', { grade_id: grade.id, subject_id: subject.id, language }, { preserveScroll: true })}>Fill every topic</Button>
                    )}
                </div>
                <Card className="!p-4">
                    <p className="text-sm font-bold">AI spend this month</p>
                    <p className="font-display text-2xl font-extrabold">US${budget.spent.toFixed(2)} <span className="text-base font-bold text-lumora-muted">of {budget.limit}</span></p>
                    <div className="mt-2 h-2 rounded-full bg-lumora-canvas" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label="Budget used">
                        <div className={`h-2 rounded-full ${pct >= 90 ? 'bg-[#B42318]' : 'bg-lumora-yellow'}`} style={{ width: `${pct}%` }} />
                    </div>
                    <p className="mt-1 text-xs text-lumora-muted">Bulk generation pauses at the limit (HQ → Settings).</p>
                </Card>
            </div>

            {!aiReady && <div className="mb-5"><Alert tone="warning">No AI provider is set up, so nothing can be generated yet. Add one in HQ → Integrations → AI.</Alert></div>}

            <Card className="overflow-x-auto !p-0">
                <table className="w-full text-sm">
                    <thead className="bg-lumora-canvas text-left text-xs uppercase tracking-wide text-lumora-muted">
                        <tr>
                            <th className="px-4 py-3">Topic</th><th className="px-2 py-3">Explanation</th><th className="px-2 py-3">Examples</th>
                            {[1, 2, 3, 4, 5].map((d) => <th key={d} className="px-2 py-3 text-center">Level {d}</th>)}
                            <th className="px-2 py-3">Needs attention</th><th className="px-2 py-3">Last run</th><th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-lumora-line">
                        {topics.map((t) => (
                            <tr key={t.uuid} className={selected?.uuid === t.uuid ? 'bg-lumora-yellow/20' : ''}>
                                <td className="px-4 py-3"><button type="button" className="text-left font-bold hover:underline" onClick={() => go({ topic: t.uuid })}>T{t.term} · {t.title}</button></td>
                                <td className="px-2 py-3">{t.coverage.explanation > 0 ? '✓' : '—'}</td>
                                <td className="px-2 py-3">{t.coverage.worked_example}/2</td>
                                {[1, 2, 3, 4, 5].map((d) => {
                                    const n = t.coverage.practice[d] ?? 0;
                                    return <td key={d} className={`px-2 py-3 text-center ${n >= perLevel ? 'text-[#067647]' : n === 0 ? 'text-lumora-muted' : ''}`}>{n}/{perLevel}</td>;
                                })}
                                <td className="px-2 py-3">{t.coverage.draft + t.coverage.withdrawn > 0 ? <StatusPill tone="red">{t.coverage.draft} draft · {t.coverage.withdrawn} withdrawn</StatusPill> : null}</td>
                                <td className="px-2 py-3">{t.job ? <span title={t.job.note ?? ''}><StatusPill tone={statusTone[t.job.status] ?? 'grey'}>{t.job.status}</StatusPill> <span className="text-xs text-lumora-muted">{t.job.at}</span></span> : '—'}</td>
                                <td className="px-4 py-3 text-right">{aiReady && <Button variant="ghost" className="!py-1.5 text-xs" onClick={() => router.post(`/hq/content/topics/${t.id}/fill`, { language }, { preserveScroll: true })}>Fill</Button>}</td>
                            </tr>
                        ))}
                        {topics.length === 0 && <tr><td colSpan={11} className="px-4 py-6 text-lumora-muted">No live topics for this subject yet. Build them in HQ → Curriculum first.</td></tr>}
                    </tbody>
                </table>
            </Card>

            <Blueprints blueprints={blueprints} topic={selected ? topics.find((t) => t.uuid === selected.uuid) ?? null : null} />

            {selected && (
                <section className="mt-6" aria-label={`Items for ${selected.title}`}>
                    <h2 className="mb-3 font-display text-xl font-extrabold">{selected.title}</h2>
                    <div className="mb-3 flex flex-wrap gap-2" aria-label="Filter the bank">
                        <Select aria-label="Format" value={filter.type} onChange={(e) => setFilter({ ...filter, type: e.target.value })}>
                            <option value="">All formats</option><option value="teaching">Explanations and examples</option>
                            {['multiple_choice', 'numeric', 'picture_choice', 'drag_drop', 'match', 'build', 'number_line', 'fraction_bars'].map((t) => <option key={t} value={t}>{t.replace('_', ' ')}</option>)}
                        </Select>
                        <Select aria-label="Difficulty" value={filter.difficulty} onChange={(e) => setFilter({ ...filter, difficulty: e.target.value })}><option value="">All levels</option>{[1, 2, 3, 4, 5].map((d) => <option key={d} value={d}>Level {d}</option>)}</Select>
                        <Select aria-label="Skill" value={filter.skill} onChange={(e) => setFilter({ ...filter, skill: e.target.value })}><option value="">All skills</option>{skills.map((s) => <option key={s} value={s}>{s}</option>)}</Select>
                        <Select aria-label="Status" value={filter.status} onChange={(e) => setFilter({ ...filter, status: e.target.value })}><option value="">All statuses</option>{['published', 'checking', 'draft', 'withdrawn'].map((s) => <option key={s} value={s}>{s}</option>)}</Select>
                        <span className="self-center text-sm text-lumora-muted">{shownItems.length} of {selected.items.length}</span>
                    </div>
                    <div className="space-y-3">
                        {shownItems.map((i) => <ItemCard key={i.uuid} item={i} />)}
                        {selected.items.length === 0 && <Card><p className="text-sm text-lumora-muted">Nothing generated yet.</p></Card>}
                    </div>
                </section>
            )}
            {subject?.id !== undefined && <GlossaryCard subjectId={subject.id} subjectName={subject.name} terms={props.glossary} keepEnglish={props.keepEnglishTerms} />}
        </HqLayout>
    );
}

function preview(item: Item): string {
    const b = item.body ?? {};
    return String(b.title ?? b.problem ?? b.stem ?? '');
}

function ItemCard({ item }: { item: Item }) {
    const canEdit = !!usePage<{ auth: { can: Record<string, boolean> } | null }>().props.auth?.can.content_edit;
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(false);
    const form = useForm({ body: JSON.stringify(item.body, null, 2) });

    return (
        <Card className="!p-4">
            <div className="flex flex-wrap items-center gap-2">
                <StatusPill tone={statusTone[item.status] ?? 'grey'}>{item.status}</StatusPill>
                <span className="text-xs font-bold uppercase text-lumora-muted">{typeLabel[item.type]}{item.difficulty ? ` · level ${item.difficulty}` : ''}{item.source === 'human' ? ' · edited' : ''}</span>
                {item.reports > 0 && <StatusPill tone="red">{item.reports} report{item.reports > 1 ? 's' : ''}</StatusPill>}
                <button type="button" className="min-w-0 flex-1 truncate text-left font-bold hover:underline" onClick={() => setOpen(!open)}>{preview(item)}</button>
                {item.checks.map((c) => <StatusPill key={c.check} tone={c.result === 'pass' ? 'green' : 'red'}>{c.check.replace('_', ' ')}</StatusPill>)}
            </div>
            {open && (
                <div className="mt-3 space-y-3 text-sm">
                    {item.checks.filter((c) => c.result === 'fail').map((c) => (
                        <Alert key={c.check} tone="error">{c.check.replace('_', ' ')}: {String((c.details?.note as string) ?? ((c.details?.problems as string[]) ?? []).join(' '))}</Alert>
                    ))}
                    {item.checks.find((c) => c.check === 'ai_review')?.details?.scores ? (
                        <p className="text-lumora-muted">Review scores: {Object.entries(item.checks.find((c) => c.check === 'ai_review')!.details!.scores as Record<string, number>).map(([k, v]) => `${k.replace('_', ' ')} ${v}`).join(' · ')}</p>
                    ) : null}
                    {item.type === 'practice_item' && item.body && !editing && <Preview item={item} />}
                    {editing ? (
                        <form onSubmit={(e) => { e.preventDefault(); form.put(`/hq/content/items/${item.uuid}`, { preserveScroll: true, onSuccess: () => setEditing(false) }); }} className="space-y-2">
                            <textarea aria-label="Item JSON" rows={14} className="w-full rounded-xl border border-lumora-line p-3 font-mono text-xs" value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                            {form.errors.body && <Alert tone="error">{form.errors.body}</Alert>}
                            <div className="flex gap-2"><Button type="submit" loading={form.processing}>Save and check</Button><Button type="button" variant="ghost" onClick={() => setEditing(false)}>Cancel</Button></div>
                        </form>
                    ) : (
                        <pre className="max-h-80 overflow-auto rounded-xl bg-lumora-canvas p-3 text-xs">{JSON.stringify(item.body, null, 2)}</pre>
                    )}
                    <div className="flex flex-wrap items-center gap-2">
                        {canEdit && !editing && <Button variant="ghost" className="!py-1.5 text-xs" onClick={() => setEditing(true)}>Edit</Button>}
                        {item.status === 'published' && <Button variant="ghost" className="!py-1.5 text-xs" onClick={() => router.post(`/hq/content/items/${item.uuid}/withdraw`, {}, { preserveScroll: true })}>Withdraw and replace</Button>}
                        {item.status === 'draft' && <Button variant="ghost" className="!py-1.5 text-xs" onClick={() => router.post(`/hq/content/items/${item.uuid}/retry`, {}, { preserveScroll: true })}>Try again</Button>}
                        <span className="text-xs text-lumora-muted">Versions:</span>
                        {item.versions.map((v) => (
                            <span key={v.id} className="text-xs">
                                v{v.number}{v.by_human ? ' (HQ)' : ''}{v.number === item.published_version ? ' · live' : ''}
                                {canEdit && v.number !== item.published_version && (
                                    <button type="button" className="ml-1 font-bold text-lumora-coral underline" onClick={() => router.post(`/hq/content/items/${item.uuid}/rollback/${v.id}`, {}, { preserveScroll: true })}>use</button>
                                )}
                            </span>
                        ))}
                    </div>
                </div>
            )}
        </Card>
    );
}

/** Try a question as a learner would (Sprint 4B), marked with the same shared rules as the server. */
function Preview({ item }: { item: Item }) {
    const [result, setResult] = useState<Mark | null>(null);
    const [key, setKey] = useState(0);
    const body = item.body as unknown as QuestionBody;
    const question = { ...(forLearner(body) as Omit<LearnerQuestion, 'uuid'>), uuid: `${item.uuid}-${key}`, multiple: Array.isArray((body as { correct?: unknown }).correct) } as LearnerQuestion;
    return (
        <div className="rounded-xl border border-lumora-line p-4">
            <p className="mb-2 text-xs font-bold uppercase text-lumora-muted">Preview · {body.interaction.replace('_', ' ')}</p>
            <p className="mb-3 font-bold">{body.stem}</p>
            <QuestionView key={key} question={question} world="rising" disabled={result !== null} onAnswer={(r) => setResult(mark(body, r))} />
            {result && (
                <div className="mt-3 flex flex-wrap items-center gap-2">
                    <StatusPill tone={result.correct ? 'green' : 'red'}>{result.correct ? 'Correct' : `Not correct · ${Math.round(result.partial * 100)}% right`}</StatusPill>
                    {result.misconception && <span className="text-sm text-lumora-muted">Misconception: {result.misconception}</span>}
                    <button type="button" className="text-sm font-bold underline" onClick={() => { setResult(null); setKey((k) => k + 1); }}>Try again</button>
                </div>
            )}
        </div>
    );
}

/** Test blueprints (Sprint 4C): defaults for every topic, and an override for the selected one. */
function Blueprints({ blueprints, topic }: { blueprints: Blueprint[]; topic: TopicRow | null }) {
    const canEdit = !!usePage<{ auth: { can: Record<string, boolean> } | null }>().props.auth?.can.content_edit;
    const rows = (['check', 'test'] as const).map((kind) => ({ kind, value: blueprints.find((b) => b.kind === kind && b.topic) ?? blueprints.find((b) => b.kind === kind && !b.topic) }));
    return (
        <Card className="mt-6">
            <h2 className="font-display text-lg font-extrabold">Topic checks and tests {topic ? `· ${topic.title}` : '· defaults'}</h2>
            <p className="mb-3 text-sm text-lumora-muted">Standard learners get the check; Premium and Platinum get the test. Easy is levels 1–2, medium level 3, hard levels 4–5. {topic ? 'Saving here overrides the default for this topic only.' : 'Pick a topic to override it for that topic.'}</p>
            <div className="grid gap-4 md:grid-cols-2">
                {rows.map(({ kind, value }) => value && <BlueprintForm key={`${kind}-${value.id}-${topic?.id ?? 0}`} kind={kind} value={value} topicId={topic?.id ?? null} canEdit={canEdit} />)}
            </div>
        </Card>
    );
}

function BlueprintForm({ kind, value, topicId, canEdit }: { kind: 'check' | 'test'; value: Blueprint; topicId: number | null; canEdit: boolean }) {
    const form = useForm({ topic_id: topicId, kind, bands: value.bands, minutes: value.minutes, calculator: value.calculator, pass_percent: value.pass_percent });
    const total = form.data.bands.easy + form.data.bands.medium + form.data.bands.hard;
    const num = (v: string) => Math.max(0, Math.min(30, Number(v.replace(/\D/g, '') || 0)));
    return (
        <form className="space-y-2 rounded-xl border border-lumora-line p-4" onSubmit={(e) => { e.preventDefault(); form.put('/hq/content/blueprints', { preserveScroll: true }); }}>
            <div className="flex items-center justify-between"><p className="font-bold">{kind === 'check' ? 'Topic check' : 'Topic test'} · {total} questions</p>{value.topic && <StatusPill tone="yellow">This topic</StatusPill>}</div>
            <div className="grid grid-cols-3 gap-2">
                {(['easy', 'medium', 'hard'] as const).map((b) => (
                    <Field key={b} label={b[0]!.toUpperCase() + b.slice(1)} htmlFor={`${kind}-${b}`} error={(form.errors as Record<string, string>)[`bands.${b}`]}>
                        <TextInput id={`${kind}-${b}`} inputMode="numeric" disabled={!canEdit} value={String(form.data.bands[b])} onChange={(e) => form.setData('bands', { ...form.data.bands, [b]: num(e.target.value) })} />
                    </Field>
                ))}
            </div>
            <div className="grid grid-cols-2 gap-2">
                <Field label="Minutes (guide)" htmlFor={`${kind}-min`}><TextInput id={`${kind}-min`} inputMode="numeric" disabled={!canEdit} value={String(form.data.minutes)} onChange={(e) => form.setData('minutes', num(e.target.value) * 1 || 1)} /></Field>
                <Field label="Pass mark %" htmlFor={`${kind}-pass`}><TextInput id={`${kind}-pass`} inputMode="numeric" disabled={!canEdit} value={String(form.data.pass_percent)} onChange={(e) => form.setData('pass_percent', Math.min(100, Number(e.target.value.replace(/\D/g, '') || 0)))} /></Field>
            </div>
            <label className="flex items-center gap-2 text-sm font-bold"><input type="checkbox" disabled={!canEdit} checked={form.data.calculator} onChange={(e) => form.setData('calculator', e.target.checked)} /> Calculator allowed</label>
            {canEdit && (
                <div className="flex gap-2">
                    <Button type="submit" loading={form.processing}>{topicId ? 'Save for this topic' : 'Save default'}</Button>
                    {value.topic && topicId && <Button type="button" variant="ghost" onClick={() => router.delete(`/hq/content/blueprints/${value.id}`, { preserveScroll: true })}>Use the default</Button>}
                </div>
            )}
        </form>
    );
}

/** Sprint 6B: the subject's isiZulu glossary, generated by one model and confirmed by a second (S6-5). */
function GlossaryCard({ subjectId, subjectName, terms, keepEnglish }: { subjectId: number; subjectName: string; terms: Props['glossary']; keepEnglish: boolean }) {
    const active = terms.filter((t) => t.status === 'active');
    return (
        <Card className="mt-6 space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold">isiZulu glossary{subjectName ? ` · ${subjectName}` : ''}</h2>
                    <p className="text-sm text-lumora-muted">Built from published lessons; a second model must agree before a term is used. Terms reported 3 times are rewritten automatically. {active.length} terms in use.</p>
                </div>
                <Button type="button" onClick={() => router.post('/hq/content/glossary', { subject_id: subjectId, action: 'build' }, { preserveScroll: true })}>Build or add terms</Button>
            </div>
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={keepEnglish} onChange={(e) => router.post('/hq/content/glossary', { subject_id: subjectId, action: e.target.checked ? 'keep_english' : 'translate_terms' }, { preserveScroll: true })} />
                Keep subject terms in English with the isiZulu beside them (recommended for exam subjects)
            </label>
            {terms.length > 0 && (
                <div className="max-h-96 overflow-y-auto">
                    <table className="w-full text-sm">
                        <thead><tr className="text-left text-lumora-muted"><th className="py-1">Term</th><th>isiZulu</th><th>Reports</th><th /></tr></thead>
                        <tbody>
                            {terms.map((t) => (
                                <tr key={t.id} className={`border-t border-lumora-line ${t.status !== 'active' ? 'opacity-50' : ''}`}>
                                    <td className="py-1.5 pr-2 font-medium">{t.term}</td>
                                    <td className="pr-2">{t.translation}{t.source === 'regenerated' && <span className="ml-1 text-xs text-lumora-muted">(rewritten)</span>}</td>
                                    <td>{t.reports}</td>
                                    <td className="text-right">{t.status === 'active' && <Button type="button" variant="ghost" onClick={() => router.post(`/hq/content/glossary/${t.id}/withdraw`, {}, { preserveScroll: true })}>Withdraw</Button>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </Card>
    );
}
