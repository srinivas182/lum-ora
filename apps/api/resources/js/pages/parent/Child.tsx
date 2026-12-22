import { lessonTime } from '@lumora/core';
import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AvatarBuilder } from '../../components/avatar';
import { PlanTab } from '../../components/billing';
import OwnLoginFlow from '../../components/OwnLoginFlow';
import { ChildBadge, ChildFields, childProblems, ConsentList, type ChildDraft, type ConsentItem } from '../../components/family';
import ParentLayout from '../../components/ParentLayout';
import { Alert, ArrowLeft, Button, Card, Field, TextInput, WorldChip } from '../../components/ui';
import { api, MASTERY_LABEL, messageOf, type Grade, type Learner, type LearnerPlan, type MasteryView, type PlacementResult, type CalendarView, type LumMessage, type LessonLists, type LessonView, type OpportunityApplicationView, ApiError } from '../../lib/api';
import { GoalPicker } from '../../components/LearningCalendar';
import { RateLesson } from '../../components/HelpNow';
import { ChildOverview } from '../../components/ParentDashboard';
import { ParentCareersCard } from '../../components/Careers';
import { ParentPortfolioCard } from '../../components/PortfolioBody';
import { SchoolLinkCard } from '../../components/SchoolLink';
import { ParentStrengthCard, SparkCards } from '../../components/StrengthMap';
import { NotificationSettings } from '../../components/NotificationSettings';
import { tr } from '../../lib/i18n';

interface ConsentState {
    policy_version: string;
    needs_reconsent: boolean;
    purposes: (ConsentItem & { granted: boolean })[];
}

interface HistoryEntry {
    purpose: string;
    title: string;
    granted: boolean;
    policy_version: string;
    recorded_at: string;
    channel: string;
    source: string;
    changed_by: string | null;
}

interface ExportEntry {
    id: string;
    status: 'queued' | 'ready' | 'expired' | 'failed';
    requested_at: string;
    expires_at: string | null;
}

type Tab = 'learning' | 'lessons' | 'privacy' | 'avatar' | 'plan' | 'profile' | 'login' | 'close';

const when = (iso: string) => new Date(iso).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' });
const sourceLabel = (): Record<string, string> => ({ sign_up: tr('ui.at-signup'), centre: tr('ui.privacy-centre'), re_consent: tr('ui.reconfirmed'), close: tr('ui.profile-closed'), support: tr('ui.via-support') });

/** One child: Consent & Privacy Centre, avatar, plan and payments, profile, own login (13+), close profile. */
export default function Child({ learner, grades, languages }: { learner: Learner; grades: Grade[]; languages: Record<string, string> }) {
    const [tab, setTab] = useState<Tab>(() => (typeof window === 'undefined' ? null : (['learning', 'lessons', 'plan', 'avatar'] as const).find((t) => t === new URLSearchParams(window.location.search).get('tab'))) ?? 'learning');
    const tabs: { key: Tab; label: string; show: boolean }[] = [
        { key: 'learning', label: tr('ui.learning'), show: true },
        { key: 'lessons', label: tr('room.lessonsTab'), show: learner.world.key !== 'little' },
        { key: 'privacy', label: tr('ui.consent-privacy'), show: true },
        { key: 'avatar', label: tr('ui.avatar'), show: true },
        { key: 'plan', label: tr('ui.subscription'), show: true },
        { key: 'profile', label: tr('ui.profile'), show: true },
        { key: 'login', label: tr('ui.own-login'), show: learner.can_have_own_login || learner.has_own_login },
        { key: 'close', label: tr('ui.close-profile'), show: true },
    ];

    return (
        <ParentLayout title={tr('ui.privacy-settings-title', { name: learner.first_name })}>
            <Link href="/parent" className="inline-flex items-center gap-2 text-sm font-bold text-lumora-muted hover:text-lumora-charcoal"><ArrowLeft /> {tr('ui.my-family')}</Link>
            <div className="flex flex-wrap items-center gap-4">
                <ChildBadge name={learner.first_name} world={learner.world.key} size={64} avatar={learner.avatar_set ? learner.avatar : null} />
                <div>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">{learner.display_name}</h1>
                    <div className="mt-1 flex flex-wrap items-center gap-2 text-sm text-lumora-muted">
                        <span>{tr('ui.age', { age: learner.age })}{learner.grade ? ` · ${learner.grade.name}` : ''}</span>
                        <WorldChip world={learner.world.key} />
                    </div>
                </div>
            </div>

            <div className="flex gap-1 overflow-x-auto rounded-2xl bg-white p-1 ring-1 ring-lumora-line" role="tablist">
                {tabs.filter((t) => t.show).map((t) => (
                    <button key={t.key} role="tab" aria-selected={tab === t.key} type="button" onClick={() => setTab(t.key)}
                        className={`shrink-0 rounded-xl px-4 py-2.5 font-display text-sm font-extrabold ${tab === t.key ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted hover:text-lumora-charcoal'}`}>
                        {t.label}
                    </button>
                ))}
            </div>

            {tab === 'learning' && <LearningTab learner={learner} />}
            {tab === 'lessons' && <ChildLessons learner={learner} />}
            {tab === 'lessons' && learner.age >= 14 && <ChildPlacements learner={learner} />}
            {tab === 'privacy' && <Privacy learner={learner} />}
            {tab === 'avatar' && <AvatarBuilder learnerUuid={learner.uuid} name={learner.first_name} onSaved={() => router.reload({ only: ['learner'] })} />}
            {tab === 'plan' && <PlanTab learner={learner} />}
            {tab === 'profile' && <Profile learner={learner} grades={grades} languages={languages} />}
            {tab === 'login' && <OwnLoginFlow learner={learner} />}
            {tab === 'close' && <CloseProfile learner={learner} />}
        </ParentLayout>
    );
}

function Privacy({ learner }: { learner: Learner }) {
    const [state, setState] = useState<ConsentState | null>(null);
    const [history, setHistory] = useState<HistoryEntry[]>([]);
    const [exports, setExports] = useState<ExportEntry[]>([]);
    const [busy, setBusy] = useState<string | null>(null);
    const [confirm, setConfirm] = useState<{ purpose: string; granted: boolean } | null>(null);
    const [error, setError] = useState<string>();
    const base = `/api/v1/learners/${learner.uuid}`;

    async function load() {
        try {
            const [c, h, x] = await Promise.all([
                api<ConsentState>('GET', `${base}/consents`),
                api<{ data: HistoryEntry[] }>('GET', `${base}/consents/history`),
                api<{ data: ExportEntry[] }>('GET', `${base}/data-exports`),
            ]);
            setState(c);
            setHistory(h.data);
            setExports(x.data);
        } catch (e) {
            setError(messageOf(e));
        }
    }

    useEffect(() => { void load(); }, []);

    async function change(purpose: string, granted: boolean, reconsent = false) {
        setBusy(purpose);
        setError(undefined);
        try {
            setState(await api<ConsentState>('POST', `${base}/consents`, { purpose, granted, reconsent }));
            const h = await api<{ data: HistoryEntry[] }>('GET', `${base}/consents/history`);
            setHistory(h.data);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(null);
            setConfirm(null);
        }
    }

    async function requestExport() {
        setError(undefined);
        try {
            await api('POST', `${base}/data-exports`);
            await load();
        } catch (e) {
            setError(messageOf(e));
        }
    }

    if (!state) return <Card>{error ? <Alert tone="error">{error}</Alert> : <p className="text-lumora-muted">{tr('ui.loading')}</p>}</Card>;

    const values = Object.fromEntries(state.purposes.map((p) => [p.purpose, p.granted]));
    const confirmItem = confirm ? state.purposes.find((p) => p.purpose === confirm.purpose) : null;

    return (
        <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
            <div className="space-y-4">
                {state.needs_reconsent && (
                    <Alert tone="warning">
                        {tr('ui.policy-changed', { version: state.policy_version, name: learner.first_name })}
                        <div className="mt-2"><Button variant="dark" onClick={() => state.purposes.filter((p) => p.granted && !p.required).forEach((p) => void change(p.purpose, true, true))}>{tr('ui.confirm-current-choices')}</Button></div>
                    </Alert>
                )}
                {error && <Alert tone="error">{error}</Alert>}
                <ConsentList items={state.purposes} value={values} busy={busy} onChange={(purpose, granted) => setConfirm({ purpose, granted })} />
                {confirm && confirmItem && (
                    <div role="dialog" aria-modal="true" aria-labelledby="confirm-title" className="fixed inset-0 z-20 flex items-end justify-center bg-lumora-charcoal/50 p-4 sm:items-center">
                        <div className="w-full max-w-md space-y-4 rounded-3xl bg-white p-6 shadow-2xl">
                            <h3 id="confirm-title" className="font-display text-xl font-extrabold">{confirm.granted ? 'Allow' : tr('ui.stop')}: {confirmItem.title}</h3>
                            <p className="text-sm text-lumora-muted">{confirmItem.body}</p>
                            <p className="text-sm font-bold">{confirm.granted ? `${learner.first_name} can use this from now on.` : `${learner.first_name} will not be able to use this until you allow it again.`} We keep a record of this change.</p>
                            <div className="flex gap-2">
                                <Button variant="dark" loading={busy === confirm.purpose} onClick={() => change(confirm.purpose, confirm.granted)}>{confirm.granted ? 'Allow' : tr('ui.stop')}</Button>
                                <Button variant="ghost" onClick={() => setConfirm(null)}>{tr('common.cancel')}</Button>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            <div className="space-y-6">
                <Card>
                    <h3 className="font-display text-lg font-extrabold">{tr('ui.history')}</h3>
                    <p className="mt-1 text-sm text-lumora-muted">{tr('ui.every-choice-is-kept-and-cannot')}</p>
                    <ol className="mt-4 space-y-3">
                        {history.slice(0, 20).map((h, i) => (
                            <li key={i} className="flex gap-3 text-sm">
                                <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${h.granted ? 'bg-[#12B76A]' : 'bg-[#98A2B3]'}`} aria-hidden />
                                <div>
                                    <p className="font-bold">{h.granted ? tr('ui.allowed') : tr('ui.not-allowed')}: {h.title}</p>
                                    <p className="text-lumora-muted">{when(h.recorded_at)} · {sourceLabel()[h.source] ?? h.source} · {h.channel === 'app' ? 'app' : 'web'}{h.changed_by ? ` · ${h.changed_by}` : ''} · policy {h.policy_version}</p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </Card>
                <Card>
                    <h3 className="font-display text-lg font-extrabold">Download {learner.first_name}’s data</h3>
                    <p className="mt-1 text-sm text-lumora-muted">{tr('ui.download-everything', { name: learner.first_name })}</p>
                    <div className="mt-4 space-y-2">
                        {exports.map((x) => (
                            <div key={x.id} className="flex items-center justify-between rounded-xl bg-lumora-canvas px-3 py-2 text-sm">
                                <span>{when(x.requested_at)}</span>
                                {x.status === 'ready' ? (
                                    <span className="flex gap-3">
                                        <a className="font-bold underline decoration-lumora-yellow decoration-2 underline-offset-4" href={`/api/v1/learners/${learner.uuid}/data-exports/${x.id}/download?format=pdf`}>PDF</a>
                                        <a className="font-bold underline decoration-lumora-yellow decoration-2 underline-offset-4" href={`/api/v1/learners/${learner.uuid}/data-exports/${x.id}/download`}>JSON</a>
                                    </span>
                                ) : (
                                    <span className="font-bold text-lumora-muted">{x.status === 'queued' ? tr('ui.preparing') : x.status === 'expired' ? tr('ui.expired') : tr('ui.failed')}</span>
                                )}
                            </div>
                        ))}
                    </div>
                    <Button variant="ghost" className="mt-4" onClick={requestExport}>{tr('ui.prepare-a-download')}</Button>
                </Card>
            </div>
        </div>
    );
}

function Profile({ learner, grades, languages }: { learner: Learner; grades: Grade[]; languages: Record<string, string> }) {
    const [child, setChild] = useState<ChildDraft>({ first_name: learner.first_name, date_of_birth: learner.date_of_birth, grade_code: learner.grade?.code ?? '', home_language: learner.home_language });
    const [display, setDisplay] = useState(learner.display_name === learner.first_name ? '' : learner.display_name);
    const [errors, setErrors] = useState<Partial<Record<keyof ChildDraft, string>>>({});
    const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
    const [busy, setBusy] = useState(false);

    async function save() {
        const problems = childProblems(child);
        setErrors(problems);
        if (Object.keys(problems).length) return;
        setBusy(true);
        try {
            await api('PATCH', `/api/v1/learners/${learner.uuid}`, { ...child, grade_code: child.grade_code || null, display_name: display.trim() || null });
            setMessage({ tone: 'success', text: tr('ui.saved') });
            router.reload({ only: ['learner'] });
        } catch (e) {
            setMessage({ tone: 'error', text: messageOf(e) });
        } finally {
            setBusy(false);
        }
    }

    return (
        <Card className="max-w-2xl space-y-5">
            <ChildFields index={0} child={child} onChange={setChild} grades={grades} languages={languages} errors={errors} />
            <Field label={tr('ui.name-shown-in-the-app-optional')} htmlFor="display" hint="A nickname. Other learners never see free-text names.">
                <TextInput id="display" value={display} onChange={(e) => setDisplay(e.target.value)} />
            </Field>
            {message && <Alert tone={message.tone}>{message.text}</Alert>}
            <Button loading={busy} onClick={save}>{tr('ui.save-changes')}</Button>
        </Card>
    );
}

function CloseProfile({ learner }: { learner: Learner }) {
    const [name, setName] = useState('');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    async function close() {
        setBusy(true);
        setError(undefined);
        try {
            await api('DELETE', `/api/v1/learners/${learner.uuid}`, { confirm_name: name });
            window.location.assign('/parent');
        } catch (e) {
            setError(messageOf(e, 'confirm_name'));
            setBusy(false);
        }
    }

    return (
        <Card className="max-w-2xl space-y-4">
            <h3 className="font-display text-xl font-extrabold">Close {learner.first_name}’s profile</h3>
            <p className="text-lumora-muted">{tr('ui.close-explainer', { name: learner.first_name })}</p>
            <Field label={tr('ui.type-name-to-confirm', { name: learner.first_name })} htmlFor="confirm-name" error={error}>
                <TextInput id="confirm-name" value={name} onChange={(e) => setName(e.target.value)} invalid={!!error} />
            </Field>
            <Button variant="danger" loading={busy} disabled={name !== learner.first_name} onClick={close}>{tr('ui.close-profile')}</Button>
        </Card>
    );
}

/**
 * The child's learning plan for the parent (Sprint 3D): this term's topics per
 * subject, catch-up with "Why this?", and what the placement check found.
 */
function LearningTab({ learner }: { learner: Learner }) {
    const [plan, setPlan] = useState<LearnerPlan | null>(null);
    const [results, setResults] = useState<PlacementResult[]>([]);
    const [why, setWhy] = useState<string | null>(null);
    const [error, setError] = useState<string>();
    const [mastery, setMastery] = useState<MasteryView | null>(null);
    const [tests, setTests] = useState<{ results: { topic: string; kind: string; score: number; finished_at: string | null }[]; tests_included?: boolean } | null>(null);

    useEffect(() => {
        Promise.all([
            api<{ data: LearnerPlan }>('GET', `/api/v1/learners/${learner.uuid}/plan`),
            api<{ data: PlacementResult[] }>('GET', `/api/v1/learners/${learner.uuid}/placements/results`),
            api<{ data: NonNullable<typeof tests> }>('GET', `/api/v1/learners/${learner.uuid}/assessments`),
            api<{ data: MasteryView }>('GET', `/api/v1/learners/${learner.uuid}/mastery`),
        ]).then(([p, r, t, m]) => { setPlan(p.data); setResults(r.data); setTests(t.data); setMastery(m.data); }).catch((e) => setError(messageOf(e)));
    }, [learner.uuid]);

    if (error) return <Alert tone="error">{error}</Alert>;
    if (!plan) return <p className="text-lumora-muted">{tr('ui.loading')}</p>;
    if (!learner.onboarded) return <Card><p className="font-bold">{tr('ui.not-started-yet', { name: learner.first_name })}</p><p className="mt-1 text-sm text-lumora-muted">Open Lumora for {learner.first_name} to choose a grade, languages and goals. Their plan appears here afterwards.</p></Card>;
    if (!plan.available) return (
        <div className="space-y-5">
            <ChildOverview learnerUuid={learner.uuid} name={learner.first_name} />
            <SparkCards learnerUuid={learner.uuid} name={learner.first_name} />
            <ParentStrengthCard learnerUuid={learner.uuid} name={learner.first_name} world={learner.world.key} />
            <ParentCareersCard learnerUuid={learner.uuid} name={learner.first_name} world={learner.world.key} />
            <ParentPortfolioCard learnerUuid={learner.uuid} name={learner.first_name} world={learner.world.key} />
            <SchoolLinkCard learnerUuid={learner.uuid} name={learner.first_name} />
            <Card><p className="font-bold">{tr('ui.no-plan-yet')}</p><p className="mt-1 text-sm text-lumora-muted">{tr('ui.children-under-grade-r-play-and')}</p></Card>
        </div>
    );

    return (
        <div className="space-y-5">
            {tests?.tests_included === false && (
                <Card>
                    <p className="font-display text-lg font-extrabold">{tr('ui.full-topic-tests-and-lum-ai')}</p>
                    <p className="mt-1 text-sm text-lumora-muted">{tr('ui.premium-explainer', { name: learner.first_name })}</p>
                    <Link href={`/parent/children/${learner.uuid}?tab=plan`} className="mt-2 inline-block font-bold underline">{tr('ui.see-plans')}</Link>
                </Card>
            )}
            <ChildOverview learnerUuid={learner.uuid} name={learner.first_name} />
            <SparkCards learnerUuid={learner.uuid} name={learner.first_name} />
            <ParentStrengthCard learnerUuid={learner.uuid} name={learner.first_name} world={learner.world.key} />
            <ParentCareersCard learnerUuid={learner.uuid} name={learner.first_name} world={learner.world.key} />
            <ParentPortfolioCard learnerUuid={learner.uuid} name={learner.first_name} world={learner.world.key} />
            <SchoolLinkCard learnerUuid={learner.uuid} name={learner.first_name} />
            <DailyTarget learnerUuid={learner.uuid} name={learner.first_name} />
            <ParentWeek learnerUuid={learner.uuid} name={learner.first_name} />
            <LumChats learnerUuid={learner.uuid} name={learner.first_name} />
            <NotificationSettings learnerUuid={learner.uuid} title={tr('ui.reminders-for', { name: learner.first_name })} />
            {mastery && (
                <Card>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.mastery')}</h2>
                    <p className="mt-1 text-sm text-lumora-muted">
                        {(['mastered', 'confident', 'practising'] as const).map((l) => `${mastery.topics.filter((t) => t.level === l).length} ${MASTERY_LABEL[l].toLowerCase()}`).join(' · ')}
                        {mastery.week.limit !== null ? ` · coaching this week ${mastery.week.used} of ${mastery.week.limit}` : ''}
                    </p>
                    {(mastery.history?.length ?? 0) > 0 && (
                        <ul className="mt-3 space-y-1 text-sm">
                            {mastery.history!.slice(0, 8).map((h, i) => <li key={i}><strong>{h.title}</strong> → {MASTERY_LABEL[h.to]} <span className="text-lumora-muted">· {h.reason}</span></li>)}
                        </ul>
                    )}
                </Card>
            )}
            {(tests?.results.length ?? 0) > 0 && (
                <Card>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.recent-checks-and-tests')}</h2>
                    <ul className="mt-2 space-y-1 text-sm">{tests!.results.map((t, i) => <li key={i}>{t.topic} · {t.kind === 'test' ? 'test' : 'check'} · <strong>{Math.round(t.score)}%</strong></li>)}</ul>
                </Card>
            )}
            {results.map((r) => (
                <Card key={r.subject.code}>
                    <p className="font-display text-lg font-extrabold">
                        {r.strengthen.length === 0 ? `${r.subject.name}: ready for this term’s work.` : `We found ${r.strengthen.length} topic${r.strengthen.length === 1 ? '' : 's'} to strengthen in ${r.subject.name}.`}
                    </p>
                    {r.strengthen.length > 0 && <ul className="mt-2 list-disc pl-5 text-sm">{r.strengthen.map((s) => <li key={s.title}>{s.title} <span className="text-lumora-muted">({s.grade})</span></li>)}</ul>}
                    {r.secure_up_to && <p className="mt-2 text-sm text-lumora-muted">Secure up to: {r.secure_up_to.title} ({r.secure_up_to.grade})</p>}
                </Card>
            ))}
            <Card>
                <h2 className="font-display text-lg font-extrabold">Plan for Term {plan.term}, {plan.year}</h2>
                <div className="mt-3 space-y-5">
                    {plan.subjects.map((s) => (
                        <section key={s.code} aria-label={s.name}>
                            <p className="font-bold">{s.name} <span className="font-normal text-lumora-muted">· {s.done} of {s.total} done</span></p>
                            {s.items.length === 0 ? <p className="text-sm text-lumora-muted">{tr('ui.topics-coming-soon')}</p> : (
                                <ol className="mt-2 space-y-1.5">
                                    {s.items.map((i) => (
                                        <li key={i.topic} className="flex flex-wrap items-center gap-2 text-sm">
                                            <span aria-hidden>{i.status === 'done' ? '✓' : '○'}</span>
                                            <span className={i.kind === 'catch_up' ? 'font-bold' : ''}>{i.title}</span>
                                            {i.kind === 'catch_up' && (
                                                <>
                                                    <span className="rounded-full bg-lumora-yellow/40 px-2 py-0.5 text-xs font-bold">Catch-up · {i.grade}</span>
                                                    <button type="button" className="text-xs font-bold underline" aria-expanded={why === i.topic} onClick={() => setWhy(why === i.topic ? null : i.topic)}>{tr('strengths.why')}</button>
                                                    {why === i.topic && <span className="basis-full pl-6 text-lumora-muted">{i.reason}. The placement check showed this earlier topic needs another look first.</span>}
                                                </>
                                            )}
                                            {i.needs_work && i.kind === 'grade' && <span className="text-xs text-lumora-muted">needs practice</span>}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </section>
                    ))}
                </div>
            </Card>
        </div>
    );
}

/** Topics offered on the child's home each day (Sprint 5A). */
function DailyTarget({ learnerUuid, name }: { learnerUuid: string; name: string }) {
    const [value, setValue] = useState<number | null>(null);
    const [saved, setSaved] = useState(false);
    useEffect(() => {
        api<{ data: { daily_target: number } }>('GET', `/api/v1/learners/${learnerUuid}/home`).then((r) => setValue(r.data.daily_target)).catch(() => undefined);
    }, [learnerUuid]);
    if (value === null) return null;
    return (
        <Card>
            <label className="flex flex-wrap items-center justify-between gap-3">
                <span><span className="block font-display text-lg font-extrabold">{tr('ui.topics-a-day')}</span><span className="text-sm text-lumora-muted">How many topics {name}’s home suggests for today.</span></span>
                <select value={value} onChange={(e) => { const v = Number(e.target.value); setValue(v); setSaved(false); void api('PUT', `/api/v1/learners/${learnerUuid}/home`, { daily_target: v }).then(() => setSaved(true)); }}
                    className="min-h-11 rounded-xl border border-lumora-line px-3 font-bold">
                    {[1, 2, 3, 4, 5, 6].map((n) => <option key={n} value={n}>{n}</option>)}
                </select>
            </label>
            {saved && <p className="mt-1 text-sm text-lumora-muted">{tr('ui.saved')}</p>}
        </Card>
    );
}

/** Learning days this week and the weekly goal (Sprint 5B). */
function ParentWeek({ learnerUuid, name }: { learnerUuid: string; name: string }) {
    const [data, setData] = useState<CalendarView | null>(null);
    useEffect(() => {
        api<{ data: CalendarView }>('GET', `/api/v1/learners/${learnerUuid}/calendar`).then((r) => setData(r.data)).catch(() => undefined);
    }, [learnerUuid]);
    if (!data) return null;
    return (
        <Card>
            <h2 className="font-display text-lg font-extrabold">{tr('ui.learning-days')}</h2>
            <p className="mt-1 text-sm text-lumora-muted">{name} learned on {data.week.days.length} of a goal of {data.week.goal} days this week, and {data.days.length} days this month. There are no streaks; a missed day costs nothing.</p>
            <p className="mt-3 text-sm font-bold">{tr('ui.weekly-goal')}</p>
            <div className="mt-1"><GoalPicker learnerUuid={learnerUuid} goal={data.week.goal} onSaved={(wk) => setData({ ...data, week: wk })} /></div>
        </Card>
    );
}

type LumChat = { uuid: string; topic: string | null; first: string | null; flagged: boolean; last_message_at: string | null };

/** A younger child's Lumi chats (Sprint 5C): parents see them until 14; then they are private. */
function LumChats({ learnerUuid, name }: { learnerUuid: string; name: string }) {
    const [chats, setChats] = useState<LumChat[] | null>(null);
    const [privateNow, setPrivate] = useState<{ messages_this_week: number; safety_alerts: number } | null>(null);
    const [open, setOpen] = useState<{ uuid: string; messages: LumMessage[] } | null>(null);
    useEffect(() => {
        api<{ data: LumChat[]; meta: { private: boolean; messages_this_week?: number; safety_alerts?: number } }>('GET', `/api/v1/learners/${learnerUuid}/lum/conversations`)
            .then((r) => (r.meta.private ? setPrivate({ messages_this_week: r.meta.messages_this_week ?? 0, safety_alerts: r.meta.safety_alerts ?? 0 }) : setChats(r.data)))
            .catch((e) => { if (e instanceof ApiError && e.status === 403) setPrivate({ messages_this_week: 0, safety_alerts: 0 }); });
    }, [learnerUuid]);
    if (privateNow) return (
        <Card>
            <h2 className="font-display text-lg font-extrabold">Lum AI</h2>
            <p className="mt-1 text-sm">{name} asked Lumi {privateNow.messages_this_week} {privateNow.messages_this_week === 1 ? 'question' : 'questions'} this week.{privateNow.safety_alerts > 0 ? ` ${privateNow.safety_alerts} safety ${privateNow.safety_alerts === 1 ? 'alert' : 'alerts'} in the last 30 days.` : ''}</p>
            <p className="mt-1 text-sm text-lumora-muted">{tr('ui.teen-privacy', { name })}</p>
        </Card>
    );
    if (!chats) return null;
    return (
        <Card>
            <h2 className="font-display text-lg font-extrabold">{tr('ui.lum-ai-chats')}</h2>
            {chats.length === 0 ? <p className="mt-1 text-sm text-lumora-muted">{name} hasn’t asked Lumi anything yet.</p> : (
                <ul className="mt-2 divide-y divide-lumora-line">
                    {chats.slice(0, 10).map((c) => (
                        <li key={c.uuid} className="py-2">
                            <button type="button" className="w-full text-left" onClick={() => open?.uuid === c.uuid ? setOpen(null) : void api<{ data: { messages: LumMessage[] } }>('GET', `/api/v1/learners/${learnerUuid}/lum/conversations/${c.uuid}`).then((r) => setOpen({ uuid: c.uuid, messages: r.data.messages }))}>
                                <span className="font-bold">{c.first ?? tr('ui.photo-question')}</span>
                                <span className="block text-xs text-lumora-muted">{c.topic ?? tr('ui.free-question')}{c.last_message_at ? ` · ${new Date(c.last_message_at).toLocaleDateString('en-ZA')}` : ''}{c.flagged ? ' · flagged for care' : ''}</span>
                            </button>
                            {open?.uuid === c.uuid && (
                                <ol className="mt-2 space-y-1 rounded-xl bg-lumora-canvas p-3 text-sm">
                                    {open.messages.map((m) => <li key={m.uuid}><strong>{m.role === 'lumi' ? 'Lumi' : name}:</strong> {m.text}</li>)}
                                </ol>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

/** Sprint 17C: the child's lessons with Lumora teachers: what Lum's summary said, recordings and questions. */
/** Sprint 21B: the child's job shadowing and internship applications; offers show the practical details and wait for the parent. */
function ChildPlacements({ learner }: { learner: Learner }) {
    const [apps, setApps] = useState<OpportunityApplicationView[] | null>(null);
    const [error, setError] = useState<string | null>(null);
    const base = `/api/v1/learners/${learner.uuid}`;
    const load = () => { void api<{ data: { applications: OpportunityApplicationView[] } }>('GET', `${base}/opportunities`).then((r) => setApps(r.data.applications)).catch(() => setApps([])); };
    useEffect(load, [base]);
    const answer = async (a: OpportunityApplicationView, accept: boolean) => {
        setError(null);
        try { await api('POST', `${base}/applications/${a.uuid}/offer`, { accept }); load(); } catch (e) { setError(messageOf(e)); }
    };
    if (!apps || apps.length === 0) return null;
    return (
        <Card>
            <h2 className="font-display text-xl font-extrabold">{tr('opp.title')}</h2>
            {error && <Alert tone="error">{error}</Alert>}
            <ul className="mt-3 space-y-3">
                {apps.map((a) => (
                    <li key={a.uuid} className="rounded-2xl bg-lumora-canvas p-3 text-sm">
                        <p className="font-bold">{a.listing.title} · {a.listing.organisation}</p>
                        <p className="text-lumora-muted">{tr(`opp.st.${a.status}` as Parameters<typeof tr>[0])}{a.listing.flexible ? ` · ${tr('opp.flexible')}` : ` · ${a.listing.starts_on} – ${a.listing.ends_on}`} · {a.listing.day_start}–{a.listing.day_end}</p>
                        {a.details && (
                            <div className="mt-2 rounded-xl bg-white p-2">
                                <p className="text-xs font-bold uppercase tracking-wide">{tr('opp.details')}</p>
                                <p>📍 {a.details.address}</p>
                                <p>{tr('opp.supervisor', { name: `${a.details.supervisor ?? ''}${a.details.supervisor_title ? ` (${a.details.supervisor_title})` : ''}` })} · ☎ {a.details.work_phone}</p>
                                {a.details.offer_note && <p className="mt-1">“{a.details.offer_note}”</p>}
                                {a.listing.bring && <p className="mt-1">{tr('opp.bring', { what: a.listing.bring })}</p>}
                            </div>
                        )}
                        {a.status === 'offered' && (
                            <div className="mt-2 flex gap-2">
                                <Button onClick={() => void answer(a, true)}>{tr('opp.accept')}</Button>
                                <Button variant="ghost" onClick={() => void answer(a, false)}>{tr('opp.decline')}</Button>
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function ChildLessons({ learner }: { learner: Learner }) {
    const [lists, setLists] = useState<LessonLists | null>(null);
    const [helpNow, setHelpNow] = useState(Boolean(learner.help_now_allowed));
    const [error, setError] = useState<string | null>(null);
    const base = `/api/v1/learners/${learner.uuid}`;
    useEffect(() => { void api<{ data: { lessons: LessonLists } }>('GET', `${base}/teachers`).then((r) => setLists(r.data.lessons)).catch((e) => setError(messageOf(e))); }, [base]);
    const watch = async (l: LessonView) => {
        try { window.open((await api<{ data: { url: string } }>('GET', `${base}/lessons/${l.uuid}/recording`)).data.url, '_blank', 'noopener'); } catch (e) { setError(messageOf(e)); }
    };
    if (!lists) return error ? <Alert tone="error">{error}</Alert> : null;
    const all = [...lists.upcoming, ...lists.past];
    return (
        <Card>
            <h2 className="font-display text-xl font-extrabold">{tr('room.lessonsTab')}</h2>
            {error && <Alert tone="error">{error}</Alert>}
            {learner.age < 13 && (
                <label className="mt-3 flex items-start gap-3 rounded-2xl bg-lumora-canvas p-3">
                    <input type="checkbox" className="mt-1 h-5 w-5" checked={helpNow} onChange={(e) => { const v = e.target.checked; setHelpNow(v); void api('PUT', `${base}/help-now/setting`, { allowed: v }).catch((x) => { setHelpNow(!v); setError(messageOf(x)); }); }} />
                    <span><span className="block font-bold">{tr('help.switch', { name: learner.first_name })}</span><span className="text-sm text-lumora-muted">{tr('help.switchBody')}</span></span>
                </label>
            )}
            {all.length === 0 && <p className="text-sm text-lumora-muted">{tr('room.noLessons', { name: learner.first_name })}</p>}
            <ul className="mt-3 space-y-3">
                {all.map((l) => (
                    <li key={l.uuid} className="rounded-2xl bg-lumora-canvas p-3">
                        <p className="font-bold">{lessonTime(l.starts_at)} · {l.subject} · {l.teacher.name}</p>
                        <p className="text-sm text-lumora-muted">{tr(`tch.st.${l.status}` as Parameters<typeof tr>[0])} · R{(l.price_cents / 100).toFixed(2)}</p>
                        {l.lum_summary && <p className="mt-1 text-sm">“{l.lum_summary}”</p>}
                        {l.notes && <div className="mt-2 rounded-xl bg-white p-2 text-sm"><p className="text-xs font-bold uppercase tracking-wide">{tr('men.notes')}</p><p>{l.notes.summary}</p>{l.notes.next_steps && <p className="mt-1"><b>{tr('men.next')}:</b> {l.notes.next_steps}</p>}</div>}
                        <RateLesson base={base} lesson={l} onDone={() => void api<{ data: { lessons: LessonLists } }>('GET', `${base}/teachers`).then((r) => setLists(r.data.lessons))} />
                        {l.has_recording && <button type="button" onClick={() => void watch(l)} className="mt-2 rounded-full bg-lumora-charcoal px-4 py-1.5 text-sm font-bold text-white">{tr('room.watch')}</button>}
                    </li>
                ))}
            </ul>
        </Card>
    );
}
