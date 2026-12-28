import { Link, router } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { AvatarFigure } from '../../components/avatar';
import { MonthCalendar } from '../../components/LearningCalendar';
import { MySubjects } from '../../components/MySubjects';
import { VoiceLanguage } from '../../components/VoiceLanguage';
import { SchoolLinkCard } from '../../components/SchoolLink';
import { TEXT_SIZES, textScale } from '../../components/LearnLayout';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { WorldChip } from '../../components/ui';
import { useLowData } from '../../lib/low-data';
import { useEffect, useState } from 'react';
import { api, MASTERY_LABEL, type MasteryView } from '../../lib/api';
import { speak } from '../../lib/speech';
import { tr } from '../../lib/i18n';

/** Me: avatar, world, low-data mode, portfolio; switch learner (behind the parent gate) or sign out. */
export default function Me({ learner, ownLogin }: LearnPageProps) {
    const w = worlds[learner.world.key];
    const lowData = useLowData();
    return (
        <LearnLayout title="Me" active="me">
            <div className="flex flex-wrap items-center gap-5 rounded-[var(--lm-radius-lg)] border bg-white p-5" style={{ borderColor: w.colors.border }}>
                <AvatarFigure choice={learner.avatar} world={learner.world.key} size={120} title={`${learner.first_name}'s avatar`} />
                <div className="space-y-2">
                    <h1 className="font-display text-3xl font-extrabold">{learner.display_name}</h1>
                    <p className="text-sm" style={{ color: w.colors.textMuted }}>{tr('ui.your-world', { world: w.band })}{learner.grade ? ` · ${learner.grade.name}` : ''}</p>
                    <WorldChip world={learner.world.key} />
                    <div className="flex flex-wrap gap-2 pt-2">
                        <Link href="/learn/avatar" className="rounded-2xl bg-lumora-charcoal px-4 py-2.5 font-display font-extrabold text-white">{learner.avatar_set ? tr('ui.change-my-avatar') : tr('ui.make-my-avatar')}</Link>
                        <Link href="/learn/portfolio" className="rounded-2xl px-4 py-2.5 font-display font-extrabold ring-1 ring-lumora-line">{tr('ui.my-portfolio')}</Link>
                    </div>
                </div>
            </div>

            <Progress learnerUuid={learner.uuid} world={learner.world.key} />
            <MonthCalendar learnerUuid={learner.uuid} world={learner.world.key} />
            <MySubjects learnerUuid={learner.uuid} world={learner.world.key} />
            <VoiceLanguage learnerUuid={learner.uuid} border={worlds[learner.world.key].colors.border} />
            {ownLogin && <SchoolLinkCard learnerUuid={learner.uuid} name={learner.first_name} />}
            <TextSize border={w.colors.border} />

            <fieldset className="space-y-3 rounded-[var(--lm-radius-lg)] border bg-white p-5" style={{ borderColor: w.colors.border }}>
                <legend className="px-1 font-display text-lg font-extrabold">{tr('me.lowData')}{lowData.enabled ? ` · ${tr('ui.on')}` : ''}</legend>
                <p className="text-sm" style={{ color: w.colors.textMuted }}>{tr('ui.turns-off-moving-animations-and-loads')}</p>
                <div className="flex gap-1 rounded-2xl bg-lumora-canvas p-1" role="radiogroup">
                    {(['auto', 'on', 'off'] as const).map((p) => (
                        <button key={p} type="button" role="radio" aria-checked={lowData.preference === p} onClick={() => lowData.setPreference(p)}
                            className={`min-h-11 flex-1 rounded-xl font-display text-sm font-extrabold ${lowData.preference === p ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted'}`}>
                            {p === 'auto' ? tr('ui.automatic') : p === 'on' ? tr('ui.always-on') : tr('ui.off')}
                        </button>
                    ))}
                </div>
            </fieldset>

            {ownLogin && <button type="button" onClick={() => router.post('/sign-out')} className="font-bold underline">{tr('me.signOut')}</button>}
        </LearnLayout>
    );
}

/** Badges and topic levels (Sprint 4D): words, not numbers or points. New badges are celebrated once. */
function Progress({ learnerUuid, world }: { learnerUuid: string; world: keyof typeof worlds }) {
    const w = worlds[world];
    const [data, setData] = useState<MasteryView | null>(null);
    useEffect(() => {
        api<{ data: MasteryView }>('GET', `/api/v1/learners/${learnerUuid}/mastery`).then((r) => {
            setData(r.data);
            const fresh = r.data.badges.filter((b) => b.new);
            if (fresh.length > 0) {
                if (world === 'little') speak(`You earned a new badge: ${fresh[0]!.name}!`);
                void api('POST', `/api/v1/learners/${learnerUuid}/badges/seen`);
            }
        }).catch(() => undefined);
    }, [learnerUuid, world]);
    if (!data) return null;
    const earned = data.badges.filter((b) => b.earned_at);
    const review = data.topics.filter((t) => t.review_due);
    const card = { borderColor: w.colors.border, borderRadius: w.radius.lg };
    return (
        <>
            {review.length > 0 && (
                <div className="border bg-white p-5" style={card}>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.time-for-a-quick-review')}</h2>
                    <ul className="mt-2 flex flex-wrap gap-2">{review.map((t) => <li key={t.uuid}><Link href={`/learn/topics/${t.uuid}/coach`} className="inline-block rounded-full border px-3 py-1.5 font-bold" style={{ borderColor: w.colors.border }}>{t.title}</Link></li>)}</ul>
                </div>
            )}
            <section className="border bg-white p-5" style={card} aria-label={tr('ui.my-badges')}>
                <h2 className="font-display text-lg font-extrabold">{tr('ui.my-badges')}</h2>
                <ul className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {data.badges.map((b) => (
                        <li key={b.key} className={`relative flex flex-col items-center gap-1 rounded-2xl p-3 text-center ${b.earned_at ? '' : 'opacity-40 grayscale'}`} style={{ background: b.earned_at ? w.colors.accentSoft : w.colors.surface }}>
                            {b.new && <span className="absolute right-2 top-2 rounded-full px-2 py-0.5 text-[10px] font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{tr('ui.new')}</span>}
                            <span className="text-4xl motion-safe:animate-[pulse_1s_ease-in-out_1]" aria-hidden>{b.icon}</span>
                            <span className="font-bold">{b.name}</span>
                            <span className="text-xs opacity-75">{b.earned_at ? b.description : `To earn: ${b.description.charAt(0).toLowerCase()}${b.description.slice(1)}`}</span>
                        </li>
                    ))}
                </ul>
                {earned.length === 0 && <p className="mt-2 text-sm opacity-75">{tr('ui.practise-with-your-coach-to-earn')}</p>}
            </section>
            {data.topics.some((t) => t.level !== 'not_started') && (
                <section className="border bg-white p-5" style={card} aria-label={tr('ui.my-topics')}>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.my-topics')}</h2>
                    <ul className="mt-2 divide-y" style={{ borderColor: w.colors.border }}>
                        {data.topics.filter((t) => t.level !== 'not_started').map((t) => (
                            <li key={t.uuid} className="flex items-center justify-between gap-3 py-2">
                                <Link href={`/learn/topics/${t.uuid}`} className="font-bold hover:underline">{t.title}</Link>
                                <span className="rounded-full px-3 py-1 text-xs font-extrabold" style={{ background: t.level === 'mastered' ? w.colors.primary : w.colors.accentSoft, color: t.level === 'mastered' ? w.colors.onPrimary : w.colors.text }}>{t.level === 'mastered' ? '★ ' : ''}{MASTERY_LABEL[t.level]}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {data.week.limit !== null && <p className="text-sm opacity-75">{tr('ui.coaching-week', { used: data.week.used, limit: data.week.limit })}</p>}
        </>
    );
}

/** Sprint 11B: bigger text on this browser (the app follows the phone's own text size). */
function TextSize({ border }: { border: string }) {
    const [scale, setScale] = useState(textScale());
    const choose = (v: number) => {
        try { localStorage.setItem('lumora.textScale', String(v)); } catch { /* ignore */ }
        setScale(v);
        window.location.reload();
    };
    return (
        <fieldset className="flex flex-wrap items-center gap-2 rounded-[var(--lm-radius-lg)] border bg-white p-4" style={{ borderColor: border }}>
            <legend className="sr-only">{tr('a11y.textSize')}</legend>
            <span className="mr-2 font-bold" aria-hidden>{tr('a11y.textSize')}</span>
            {TEXT_SIZES.map((v, i) => (
                <button key={v} type="button" aria-pressed={scale === v} onClick={() => choose(v)} className="min-h-11 min-w-11 rounded-xl px-3 font-display font-extrabold ring-1 ring-lumora-line" style={{ fontSize: `${1 + i * 0.25}rem`, background: scale === v ? '#17202D' : 'white', color: scale === v ? 'white' : '#17202D' }}>A</button>
            ))}
        </fieldset>
    );
}
