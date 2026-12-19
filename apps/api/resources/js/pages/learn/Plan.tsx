import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { Alert, Lumi } from '../../components/ui';
import { api, MASTERY_LABEL, messageOf, type LearnerPlan, type PlanItem } from '../../lib/api';
import { speak } from '../../lib/speech';
import { tr } from '../../lib/i18n';

/**
 * "My plan" (Sprint 3D), the same design as the app:
 * - Sunny Clay: three big picture cards for today, read aloud.
 * - Sunrise Trail: a trail of stops per subject.
 * - The Studio: a weekly list with progress per subject.
 * Catch-up stops say why they are there ("Needed for Fractions").
 */
export default function Plan({ learner }: LearnPageProps) {
    const [plan, setPlan] = useState<LearnerPlan | null>(null);
    const [error, setError] = useState<string>();
    const [subject, setSubject] = useState<string | null>(null);
    const world = learner.world.key;
    const w = worlds[world];

    useEffect(() => {
        api<{ data: LearnerPlan }>('GET', `/api/v1/learners/${learner.uuid}/plan`)
            .then((r) => { setPlan(r.data); setSubject(r.data.subjects[0]?.code ?? null); })
            .catch((e) => setError(messageOf(e)));
    }, [learner.uuid]);

    if (error) return <LearnLayout title={tr('ui.my-plan')} active="learn"><Alert tone="error">{error}</Alert></LearnLayout>;
    if (!plan) return <LearnLayout title={tr('ui.my-plan')} active="learn"><p>{tr('ui.loading')}</p></LearnLayout>;

    if (!plan.available) {
        return (
            <LearnLayout title={tr('ui.my-plan')} active="learn">
                <Header world={world} title={world === 'little' ? tr('ui.play-and-explore') : tr('ui.my-plan')} />
                <div className="flex items-center gap-4 rounded-3xl border p-5" style={{ borderColor: w.colors.border, background: w.colors.surface }}>
                    <Lumi size={64} mood="thinking" />
                    <p className="font-bold">{learner.grade?.code?.startsWith('EY') ? tr('ui.stories-sounds-counting-and-shapes-are') : tr('ui.your-plan-appears-here-once-youve')}</p>
                </div>
            </LearnLayout>
        );
    }

    return (
        <LearnLayout title={tr('ui.my-plan')} active="learn">
            <Header world={world} title={world === 'little' ? tr('ui.today') : tr('ui.my-plan')} sub={tr('ui.term-year', { term: plan.term ?? '', year: plan.year ?? '' })} />

            {world === 'little' ? (
                <div className="grid gap-4 sm:grid-cols-3">
                    {plan.today.map((item, i) => (
                        <TopicLink key={item.topic} item={item} className="flex min-h-48 flex-col items-center justify-center gap-3 p-5 text-center" style={{ background: [w.colors.accentSoft, w.colors.surface, w.colors.accentSoft][i % 3], borderColor: w.colors.border, borderRadius: w.radius.lg }}
                            onFocus={() => speak(item.title, learner.home_language ?? 'en')}>
                            <span className="text-6xl" aria-hidden>{['🌟', '🎈', '🧩'][i % 3]}</span>
                            <span className="font-display text-2xl font-extrabold">{item.title}</span>
                            {!item.ready && <span className="text-sm font-bold opacity-70">{tr('ui.coming-soon')}</span>}
                        </TopicLink>
                    ))}
                    {plan.today.length === 0 && <p className="text-xl font-bold">{tr('ui.all-done-for-now')}</p>}
                </div>
            ) : (
                <>
                    {plan.today.length > 0 && (
                        <section aria-label={tr('ui.next-up')}>
                            <h2 className="mb-2 font-display text-lg font-extrabold">{tr('ui.next-up')}</h2>
                            <div className="grid gap-3 sm:grid-cols-3">
                                {plan.today.map((item) => (
                                    <TopicLink key={item.topic} item={item} className="block border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.md }}>
                                        <Badge item={item} />
                                        <span className="mt-1 block font-bold">{item.title}</span>
                                    </TopicLink>
                                ))}
                            </div>
                        </section>
                    )}

                    <div className="flex gap-2 overflow-x-auto pb-1" role="tablist" aria-label={tr('ui.subjects')}>
                        {plan.subjects.map((s) => (
                            <button key={s.code} role="tab" type="button" aria-selected={subject === s.code} onClick={() => setSubject(s.code)}
                                className="shrink-0 rounded-full border px-4 py-2 text-sm font-bold"
                                style={subject === s.code ? { background: w.colors.text, color: w.colors.surface, borderColor: w.colors.text } : { background: w.colors.surface, borderColor: w.colors.border }}>
                                {s.name} <span className="opacity-70">{s.done}/{s.total}</span>
                            </button>
                        ))}
                    </div>

                    {plan.subjects.filter((s) => s.code === subject).map((s) => (
                        s.items.length === 0 ? (
                            <p key={s.code} className="rounded-2xl border p-5 font-bold" style={{ borderColor: w.colors.border, background: w.colors.surface }}>{tr('ui.subject-coming-soon', { subject: s.name })}</p>
                        ) : world === 'rising' ? (
                            <ol key={s.code} className="relative ml-4 space-y-4 border-l-4 border-dashed pl-8" style={{ borderColor: w.colors.border }} aria-label={`${s.name} trail`}>
                                {s.items.map((item) => (
                                    <li key={item.topic} className="relative">
                                        <span className="absolute -left-[46px] top-3 flex size-8 items-center justify-center rounded-full border-4 text-sm font-bold"
                                            style={{ background: item.status === 'done' ? w.colors.primary : w.colors.surface, borderColor: item.kind === 'catch_up' ? w.colors.accent : w.colors.border }} aria-hidden>
                                            {item.status === 'done' ? '✓' : ''}
                                        </span>
                                        <TopicLink item={item} className="block border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.md }}>
                                            <Badge item={item} />
                                            <span className="mt-1 block font-bold">{item.title}</span>
                                        </TopicLink>
                                    </li>
                                ))}
                            </ol>
                        ) : (
                            <ul key={s.code} className="divide-y rounded-2xl border" style={{ borderColor: w.colors.border, background: w.colors.surface }}>
                                {s.items.map((item) => (
                                    <li key={item.topic}>
                                        <TopicLink item={item} className="flex items-center gap-4 px-4 py-3">
                                            <span className="w-6 text-center font-bold" aria-label={item.status === 'done' ? tr('discovery.done') : 'To do'}>{item.status === 'done' ? '✓' : '○'}</span>
                                            <span className="flex-1"><span className="block font-bold">{item.title}</span><Badge item={item} /></span>
                                            {!item.ready && <span className="text-xs font-bold opacity-60">{tr('ui.coming-soon')}</span>}
                                        </TopicLink>
                                    </li>
                                ))}
                            </ul>
                        )
                    ))}
                </>
            )}
        </LearnLayout>
    );
}

function Header({ world, title, sub }: { world: keyof typeof worlds; title: string; sub?: string }) {
    return (
        <div>
            <h1 className={`font-display font-extrabold ${world === 'little' ? 'text-4xl' : 'text-3xl'}`}>{title}</h1>
            {sub && <p className="font-bold opacity-70">{sub}</p>}
        </div>
    );
}

function Badge({ item }: { item: PlanItem }) {
    if (item.review_due) return <span className="text-xs font-bold opacity-80">{tr('ui.time-for-a-quick-review')}</span>;
    if (item.mastery && item.mastery !== 'not_started' && item.kind === 'grade') return <span className="text-xs font-bold opacity-80">{item.mastery === 'mastered' ? '★ ' : ''}{MASTERY_LABEL[item.mastery]}</span>;
    if (item.kind === 'catch_up') return <span className="text-xs font-bold opacity-80">{tr('ui.catch-up')} · {item.grade} · {item.reason}</span>;
    if (item.needs_work) return <span className="text-xs font-bold opacity-80">{tr('ui.lets-work-on-this')}</span>;
    return <span className="text-xs font-bold opacity-60">{item.grade} · {tr('ui.term-n', { term: item.term })}</span>;
}

function TopicLink({ item, children, className, style, onFocus }: { item: PlanItem; children: React.ReactNode; className?: string; style?: React.CSSProperties; onFocus?: () => void }) {
    return <Link href={`/learn/topics/${item.topic}`} className={className} style={style} onFocus={onFocus} onMouseEnter={onFocus}>{children}</Link>;
}
