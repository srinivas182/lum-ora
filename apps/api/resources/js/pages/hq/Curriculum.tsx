import { router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { Alert, Button, Card, Field, Select, TextInput } from '../../components/ui';

interface Grade { id: number; code: string; name: string }
interface SubjectRow { id: number; code: string; name: string; selection: string; topics: number }
interface Checks { errors: string[]; warnings: string[]; topics: number; terms: number[]; weeks: number }
interface Version { id: number; label: string; status: 'draft' | 'active' | 'retired' | 'failed'; source: string; file: string | null; checks: Checks | null; created_at: string }
interface Prereq { id: number; title: string; grade: string; strength: string }
interface TopicRow {
    id: number; term: number; sequence: number; title: string; weeks: number | null; caps_reference: string | null; summary: string | null;
    outcomes: string[]; prerequisites: Prereq[];
}
interface CalendarYear { year: number; terms: { term: number; starts_on: string; ends_on: string }[] }
interface Props {
    calendar: CalendarYear[]; currentTerm: { year: number; term: number };
    grades: Grade[]; grade: Grade; subjects: SubjectRow[]; subject: SubjectRow | null;
    versions: { list: Version[]; shown: number | null } | never[]; topics: TopicRow[]; aiReady: boolean;
}

const selectionLabel: Record<string, string> = {
    fixed: 'Everyone', home_language: 'Home Language choice', additional_language: 'First Additional Language choice', maths: 'Maths choice', elective: 'Elective',
};
const statusTone = { active: 'green', draft: 'yellow', retired: 'grey', failed: 'red' } as const;

/**
 * HQ → Curriculum: Lumora's own map of every CAPS subject from Grade R to 12
 * (and the early years). Upload a DBE document and the AI reads it into a new
 * version, which goes live once the automatic checks pass.
 */
export default function Curriculum({ grades, grade, subjects, subject, versions, topics, aiReady, calendar, currentTerm }: Props) {
    const v = Array.isArray(versions) ? { list: [] as Version[], shown: null } : versions;
    const shown = v.list.find((x) => x.id === v.shown) ?? null;
    const go = (params: Record<string, string | number>) => router.get('/hq/curriculum', { grade: grade.code, subject: subject?.code ?? '', ...params }, { preserveScroll: true });

    return (
        <HqLayout title="Curriculum">
            <div className="mb-5 flex flex-wrap items-end gap-4">
                <Field label="Grade" htmlFor="grade">
                    <Select id="grade" value={grade.code} onChange={(e) => router.get('/hq/curriculum', { grade: e.target.value })}>
                        {grades.map((g) => <option key={g.id} value={g.code}>{g.name}</option>)}
                    </Select>
                </Field>
                <p className="max-w-2xl pb-2 text-sm text-lumora-muted">
                    Each subject has one live topic list. A new version goes live automatically when it passes the checks; learners’ history stays on the topics they were recorded against.
                </p>
            </div>

            <div className="grid gap-6 lg:grid-cols-[280px_1fr]">
                <Card className="h-fit p-2">
                    <ul aria-label="Subjects">
                        {subjects.map((s) => (
                            <li key={s.id}>
                                <button
                                    type="button"
                                    onClick={() => go({ subject: s.code })}
                                    className={`flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-sm ${subject?.id === s.id ? 'bg-lumora-yellow/40 font-bold' : 'hover:bg-lumora-canvas'}`}
                                >
                                    <span>
                                        {s.name}
                                        <span className="block text-xs text-lumora-muted">{selectionLabel[s.selection] ?? s.selection}</span>
                                    </span>
                                    {s.topics > 0 ? <StatusPill tone="green">{s.topics}</StatusPill> : <StatusPill tone="grey">none</StatusPill>}
                                </button>
                            </li>
                        ))}
                    </ul>
                </Card>

                {subject && (
                    <div className="space-y-6">
                        <Upload grade={grade} subject={subject} aiReady={aiReady} />

                        {v.list.length > 0 && (
                            <Card>
                                <h2 className="mb-3 font-display text-lg font-extrabold">Versions</h2>
                                <ul className="divide-y divide-lumora-line">
                                    {v.list.map((ver) => (
                                        <li key={ver.id} className="flex flex-wrap items-center gap-3 py-2 text-sm">
                                            <button type="button" className={`font-bold ${ver.id === v.shown ? 'underline' : ''}`} onClick={() => go({ version: ver.id })}>{ver.label}</button>
                                            <StatusPill tone={statusTone[ver.status]}>{ver.status}</StatusPill>
                                            <span className="text-lumora-muted">{ver.source === 'dbe_pdf' ? 'DBE document' : ver.source.toUpperCase()} {ver.file ? `· ${ver.file}` : ''} · {ver.created_at}</span>
                                            {ver.checks && <span className="text-lumora-muted">{ver.checks.topics} topics · {ver.checks.weeks} weeks</span>}
                                            {(ver.status === 'retired' || ver.status === 'draft') && (
                                                <Button variant="ghost" className="ml-auto !py-1.5 text-xs" onClick={() => router.post(`/hq/curriculum/versions/${ver.id}/activate`, {}, { preserveScroll: true })}>Make live</Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                                {shown?.checks && shown.checks.errors.length > 0 && (
                                    <div className="mt-3"><Alert tone="error">{shown.checks.errors.join(' ')}</Alert></div>
                                )}
                                {shown?.checks && shown.checks.warnings.length > 0 && (
                                    <div className="mt-3"><Alert tone="warning">{shown.checks.warnings.slice(0, 5).join(' ')}{shown.checks.warnings.length > 5 ? ` …and ${shown.checks.warnings.length - 5} more.` : ''}</Alert></div>
                                )}
                            </Card>
                        )}

                        {[1, 2, 3, 4].map((term) => {
                            const items = topics.filter((t) => t.term === term);
                            if (items.length === 0) return null;
                            return (
                                <section key={term} aria-label={`Term ${term}`}>
                                    <h2 className="mb-2 font-display text-lg font-extrabold">Term {term}</h2>
                                    <div className="space-y-3">{items.map((t) => <TopicCard key={t.id} topic={t} />)}</div>
                                </section>
                            );
                        })}
                        <SchoolCalendar calendar={calendar} current={currentTerm} />
                        {topics.length === 0 && <Card><p className="text-sm text-lumora-muted">No topics yet for {subject.name} in {grade.name}. Upload the DBE document or a CSV above.</p></Card>}
                    </div>
                )}
            </div>
        </HqLayout>
    );
}

function Upload({ grade, subject, aiReady }: { grade: Grade; subject: SubjectRow; aiReady: boolean }) {
    const form = useForm<{ grade_id: number; subject_id: number; file: File | null; dry_run: boolean }>({ grade_id: grade.id, subject_id: subject.id, file: null, dry_run: false });
    useEffect(() => { form.setData((d) => ({ ...d, grade_id: grade.id, subject_id: subject.id })); }, [grade.id, subject.id]);
    const isPdf = form.data.file?.name.toLowerCase().endsWith('.pdf') ?? false;
    const send = (dry: boolean) => {
        form.transform((d) => ({ ...d, dry_run: dry }));
        form.post('/hq/curriculum/upload', { forceFormData: true, preserveScroll: true, onSuccess: () => { if (!dry) form.setData('file', null); } });
    };

    return (
        <Card>
            <h2 className="font-display text-lg font-extrabold">Add a version of {subject.name}, {grade.name}</h2>
            <p className="mb-4 mt-1 text-sm text-lumora-muted">
                Upload the DBE CAPS document or Annual Teaching Plan (PDF) and the AI reads the topics per term, or upload a CSV with columns <code>term, title, weeks, caps_reference, summary, outcomes</code> (outcomes separated by <code>|</code>).
            </p>
            {!aiReady && <div className="mb-4"><Alert tone="warning">No AI provider is set up yet, so PDF reading is off. Add one in HQ → Integrations → AI. CSV import still works.</Alert></div>}
            <form className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); send(false); }}>
                <Field label="File" htmlFor="curriculum-file" error={form.errors.file}>
                    <input id="curriculum-file" type="file" accept=".pdf,.csv" className="block text-sm" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                </Field>
                {!isPdf && <Button type="button" variant="ghost" disabled={!form.data.file || form.processing} onClick={() => send(true)}>Check only</Button>}
                <Button type="submit" loading={form.processing} disabled={!form.data.file || (isPdf && !aiReady)}>{isPdf ? 'Read with AI' : 'Import'}</Button>
            </form>
        </Card>
    );
}

function TopicCard({ topic }: { topic: TopicRow }) {
    const [editing, setEditing] = useState(false);
    const form = useForm({ title: topic.title, weeks: topic.weeks ?? '', summary: topic.summary ?? '', caps_reference: topic.caps_reference ?? '', outcomes: topic.outcomes.join('\n') });

    return (
        <Card className="!p-4">
            {!editing ? (
                <div className="flex flex-wrap items-start gap-3">
                    <div className="min-w-0 flex-1">
                        <p className="font-bold">{topic.sequence}. {topic.title} {topic.weeks ? <span className="font-normal text-lumora-muted">· {topic.weeks} wk</span> : null}</p>
                        {topic.summary && <p className="mt-1 text-sm text-lumora-muted">{topic.summary}</p>}
                        {topic.outcomes.length > 0 && <ul className="mt-2 list-disc pl-5 text-sm">{topic.outcomes.map((o) => <li key={o}>{o}</li>)}</ul>}
                        <Prerequisites topic={topic} />
                    </div>
                    <div className="flex items-center gap-2">
                        {topic.caps_reference && <StatusPill tone="grey">{topic.caps_reference}</StatusPill>}
                        <Button variant="ghost" className="!py-1.5 text-xs" onClick={() => setEditing(true)}>Edit</Button>
                    </div>
                </div>
            ) : (
                <form
                    className="space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, weeks: d.weeks === '' ? null : Number(d.weeks), outcomes: d.outcomes.split('\n').map((s) => s.trim()).filter(Boolean) }));
                        form.put(`/hq/curriculum/topics/${topic.id}`, { preserveScroll: true, onSuccess: () => setEditing(false) });
                    }}
                >
                    <div className="grid gap-3 sm:grid-cols-[1fr_100px_160px]">
                        <Field label="Title" htmlFor={`t-${topic.id}`} error={form.errors.title}><TextInput id={`t-${topic.id}`} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                        <Field label="Weeks" htmlFor={`w-${topic.id}`} error={form.errors.weeks}><TextInput id={`w-${topic.id}`} inputMode="numeric" value={String(form.data.weeks)} onChange={(e) => form.setData('weeks', e.target.value.replace(/\D/g, ''))} /></Field>
                        <Field label="CAPS reference" htmlFor={`c-${topic.id}`}><TextInput id={`c-${topic.id}`} value={form.data.caps_reference} onChange={(e) => form.setData('caps_reference', e.target.value)} /></Field>
                    </div>
                    <Field label="Summary" htmlFor={`s-${topic.id}`}><TextInput id={`s-${topic.id}`} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} /></Field>
                    <Field label="Outcomes (one per line)" htmlFor={`o-${topic.id}`} error={form.errors.outcomes}>
                        <textarea id={`o-${topic.id}`} rows={4} className="w-full rounded-xl border border-lumora-line p-3 text-sm" value={form.data.outcomes} onChange={(e) => form.setData('outcomes', e.target.value)} />
                    </Field>
                    <div className="flex gap-2"><Button type="submit" loading={form.processing}>Save</Button><Button type="button" variant="ghost" onClick={() => setEditing(false)}>Cancel</Button></div>
                </form>
            )}
        </Card>
    );
}

function Prerequisites({ topic }: { topic: TopicRow }) {
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [results, setResults] = useState<{ id: number; title: string; grade: string; term: number }[]>([]);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        if (!open) return;
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            fetch(`/hq/curriculum/topics/${topic.id}/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : { data: [] }))
                .then((j: { data: typeof results }) => setResults(j.data))
                .catch(() => setResults([]));
        }, 250);
        return () => window.clearTimeout(timer.current);
    }, [q, open, topic.id]);

    return (
        <div className="mt-3 text-sm">
            <span className="font-bold">Builds on: </span>
            {topic.prerequisites.length === 0 && <span className="text-lumora-muted">nothing yet</span>}
            {topic.prerequisites.map((p) => (
                <span key={p.id} className="mr-2 inline-flex items-center gap-1 rounded-full bg-lumora-canvas px-2.5 py-1 text-xs">
                    {p.title} ({p.grade}{p.strength === 'helpful' ? ', helpful' : ''})
                    <button type="button" aria-label={`Remove ${p.title}`} className="font-bold" onClick={() => router.delete(`/hq/curriculum/topics/${topic.id}/prerequisites/${p.id}`, { preserveScroll: true })}>×</button>
                </span>
            ))}
            <button type="button" className="ml-2 font-bold text-lumora-coral underline" onClick={() => setOpen(!open)}>{open ? 'Close' : 'Add'}</button>
            {open && (
                <div className="mt-2 max-w-lg">
                    <TextInput aria-label="Search topics" placeholder="Search this subject, this grade and earlier" value={q} onChange={(e) => setQ(e.target.value)} />
                    <ul className="mt-1 max-h-56 overflow-auto rounded-xl border border-lumora-line">
                        {results.map((r) => (
                            <li key={r.id}>
                                <button
                                    type="button"
                                    className="w-full px-3 py-2 text-left hover:bg-lumora-canvas"
                                    onClick={() => router.post(`/hq/curriculum/topics/${topic.id}/prerequisites`, { requires_topic_id: r.id, strength: 'essential' }, { preserveScroll: true, onSuccess: () => setOpen(false) })}
                                >
                                    {r.title} <span className="text-lumora-muted">· {r.grade}, term {r.term}</span>
                                </button>
                            </li>
                        ))}
                        {results.length === 0 && <li className="px-3 py-2 text-lumora-muted">No matching live topics.</li>}
                    </ul>
                </div>
            )}
        </div>
    );
}

function SchoolCalendar({ calendar, current }: { calendar: CalendarYear[]; current: { year: number; term: number } }) {
    const [year, setYear] = useState(calendar[1]?.year ?? calendar[0]!.year);
    const existing = calendar.find((c) => c.year === year)?.terms ?? [];
    const blank = [1, 2, 3, 4].map((t) => existing.find((e) => e.term === t) ?? { term: t, starts_on: '', ends_on: '' });
    const form = useForm({ year, terms: blank.map(({ starts_on, ends_on }) => ({ starts_on, ends_on })) });
    useEffect(() => { form.setData({ year, terms: blank.map(({ starts_on, ends_on }) => ({ starts_on, ends_on })) }); }, [year]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <Card>
            <div className="mb-3 flex flex-wrap items-center gap-3">
                <h2 className="font-display text-lg font-extrabold">School calendar</h2>
                <StatusPill tone="dark">Now: {current.year} Term {current.term}</StatusPill>
                <Select aria-label="Year" value={year} onChange={(e) => setYear(Number(e.target.value))}>{calendar.map((c) => <option key={c.year} value={c.year}>{c.year}</option>)}</Select>
            </div>
            <p className="mb-3 text-sm text-lumora-muted">Plans use the term a date falls in; during holidays they look ahead to the next term. Without dates, terms follow the usual months.</p>
            <form className="grid gap-3 sm:grid-cols-4" onSubmit={(e) => { e.preventDefault(); form.put('/hq/curriculum/calendar', { preserveScroll: true }); }}>
                {form.data.terms.map((t, i) => (
                    <fieldset key={i} className="space-y-2 rounded-xl border border-lumora-line p-3">
                        <legend className="px-1 text-sm font-bold">Term {i + 1}</legend>
                        <Field label="Starts" htmlFor={`t${i}s`} error={(form.errors as Record<string, string>)[`terms.${i}.starts_on`]}>
                            <TextInput id={`t${i}s`} type="date" value={t.starts_on} onChange={(e) => form.setData('terms', form.data.terms.map((x, j) => (j === i ? { ...x, starts_on: e.target.value } : x)))} />
                        </Field>
                        <Field label="Ends" htmlFor={`t${i}e`}>
                            <TextInput id={`t${i}e`} type="date" value={t.ends_on} onChange={(e) => form.setData('terms', form.data.terms.map((x, j) => (j === i ? { ...x, ends_on: e.target.value } : x)))} />
                        </Field>
                    </fieldset>
                ))}
                <div className="sm:col-span-4"><Button type="submit" loading={form.processing}>Save {year}</Button></div>
            </form>
        </Card>
    );
}
