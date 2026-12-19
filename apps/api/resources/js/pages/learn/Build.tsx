import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type WorkbenchSkill } from '../../lib/api';
import { useLocale, useT } from '../../lib/i18n';

/** Build door: the Skills Workbench (Sprint 9B), the same as the app. */
export default function Build({ learner }: LearnPageProps) {
    const t = useT();
    const locale = useLocale();
    const w = worlds[learner.world.key];
    const [skills, setSkills] = useState<WorkbenchSkill[] | null>(null);
    useEffect(() => {
        void api<{ data: { skills: WorkbenchSkill[] } }>('GET', `/api/v1/learners/${learner.uuid}/skills?lang=${locale}`).then((r) => setSkills(r.data.skills)).catch(() => setSkills([]));
    }, [learner.uuid, locale]);
    return (
        <LearnLayout title={t('workbench.title')} active="build">
            <h1 className="font-display text-3xl font-extrabold">{t('workbench.title')}</h1>
            {skills?.length === 0 && <p className="rounded-3xl border p-4 font-bold" style={{ borderColor: w.colors.border, background: w.colors.surface }}>{t('workbench.skills.none')}</p>}
            {skills?.map((s) => (
                <section key={s.key} className="space-y-3 border p-4" style={{ borderColor: w.colors.border, background: w.colors.surface, borderRadius: w.radius.lg }} aria-label={s.name}>
                    <div className="flex items-center gap-3">
                        <span aria-hidden className="flex h-14 w-14 items-center justify-center text-3xl" style={{ background: s.colour + '33', borderRadius: w.radius.md }}>{s.icon}</span>
                        <div className="flex-1">
                            <h2 className="font-display text-2xl font-extrabold">{s.name}</h2>
                            <p className="text-sm" style={{ color: w.colors.textMuted }}>{s.description} · {t('workbench.progress', { n: s.passed, total: s.total })}</p>
                        </div>
                    </div>
                    {s.levels.map((l) => (
                        <div key={l.number} className="space-y-2">
                            <h3 className="font-bold">{t('workbench.level', { n: l.number, name: l.name })}</h3>
                            <ol className="grid gap-2 sm:grid-cols-2">
                                {l.challenges.map((c) => (
                                    <li key={c.uuid}>
                                        {c.state === 'locked' ? (
                                            <div className="flex items-center gap-3 border p-3 opacity-60" style={{ borderColor: w.colors.border, borderRadius: w.radius.md }} aria-disabled title={t('workbench.locked')}>
                                                <span aria-hidden>🔒</span><span className="flex-1 font-bold">{c.title}</span><span className="sr-only">{t('workbench.locked')}</span>
                                            </div>
                                        ) : (
                                            <Link href={`/learn/build/${c.uuid}`} className="flex items-center gap-3 border p-3" style={{ borderColor: w.colors.border, borderRadius: w.radius.md, background: c.state === 'passed' ? w.colors.accentSoft : 'transparent', minHeight: w.touchTarget }}>
                                                <span aria-hidden>{c.state === 'passed' ? '✅' : '🛠️'}</span>
                                                <span className="flex-1 font-bold">{c.title}</span>
                                                <span className="text-sm font-bold" style={{ color: w.colors.textMuted }}>{c.state === 'passed' ? t('workbench.state.passed') : t('workbench.minutes', { n: c.minutes })}</span>
                                            </Link>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </div>
                    ))}
                </section>
            ))}
        </LearnLayout>
    );
}
