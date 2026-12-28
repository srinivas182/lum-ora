import { Link, router } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useState } from 'react';
import { ChildBadge } from '../../components/family';
import ParentLayout from '../../components/ParentLayout';
import { FamilyOverview } from '../../components/ParentDashboard';
import { FamilyPlanCard } from '../../components/FamilyPlanCard';
import { Alert, Button, Card, Lumi, Plus, Shield, WorldChip } from '../../components/ui';
import { api, messageOf, type Account, type Learner } from '../../lib/api';
import { tr } from '../../lib/i18n';

/** "My family": each child with their world, grade and login, plus closed profiles to restore. */
export default function Home({ account, closed }: { account: Account; closed: Learner[] }) {
    const [error, setError] = useState<string>();
    const first = account.name.split(' ')[0];

    async function restore(uuid: string) {
        try {
            await api('POST', `/api/v1/learners/${uuid}/restore`);
            router.reload();
        } catch (e) {
            setError(messageOf(e));
        }
    }

    return (
        <ParentLayout title={tr('ui.my-family')}>
            <section className="relative overflow-hidden rounded-[32px] bg-lumora-charcoal p-7 text-white sm:p-9">
                <div className="pointer-events-none absolute -top-24 -right-24 h-72 w-72 rounded-full bg-lumora-yellow/25 blur-3xl" />
                <div className="relative flex items-center justify-between gap-6">
                    <div>
                        <p className="text-sm font-bold text-lumora-yellow">{tr('ui.good-to-see-you')}</p>
                        <h1 className="mt-1 font-display text-4xl font-extrabold tracking-tight">Hi {first}</h1>
                        <p className="mt-2 max-w-md text-white/70">{tr('ui.progress-weak-topics-and-the-weekly')}</p>
                    </div>
                    <div className="hidden sm:block"><Lumi size={112} /></div>
                </div>
            </section>

            {!account.has_parent_pin && (
                <Alert tone="warning">
                    {tr('ui.set-a-parent-pin-to-keep')} <Link href="/parent/account" className="font-bold underline">{tr('ui.set-pin')}</Link>
                </Alert>
            )}
            {error && <Alert tone="error">{error}</Alert>}

            {account.learners.length > 0 && <FamilyOverview />}
            {account.learners.length > 1 && <FamilyPlanCard />}
            <section aria-labelledby="children-heading" className="space-y-4">
                <div className="flex items-end justify-between">
                    <h2 id="children-heading" className="font-display text-2xl font-extrabold">{tr('ui.your-children')}</h2>
                    <div className="flex gap-2">
                        {account.learners.length > 0 && <Button onClick={() => window.location.assign('/learn')}>{tr('ui.open-lumora')}</Button>}
                        <Button variant="dark" onClick={() => window.location.assign('/sign-up')}><Plus /> {tr('who.add')}</Button>
                    </div>
                </div>

                {account.learners.length === 0 ? (
                    <Card className="text-center">
                        <p className="font-display text-lg font-extrabold">{tr('ui.no-children-yet')}</p>
                        <p className="mt-1 text-lumora-muted">{tr('ui.add-your-first-child-to-open')}</p>
                    </Card>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2">
                        {account.learners.map((l) => {
                            const w = worlds[l.world.key];
                            return (
                                <Link key={l.uuid} href={`/parent/children/${l.uuid}`} className="group overflow-hidden rounded-3xl bg-white ring-1 ring-lumora-line transition hover:-translate-y-0.5 hover:shadow-[0_14px_34px_rgba(23,32,45,0.08)]">
                                    <div className="h-2" style={{ background: w.colors.accent }} />
                                    <div className="flex items-start gap-4 p-5">
                                        <ChildBadge name={l.first_name} world={l.world.key} size={56} avatar={l.avatar_set ? l.avatar : null} />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-display text-xl font-extrabold">{l.display_name}</p>
                                            <p className="text-sm text-lumora-muted">{tr('ui.age', { age: l.age })}{l.grade ? ` · ${l.grade.name}` : ''}</p>
                                            <div className="mt-3 flex flex-wrap gap-2">
                                                <WorldChip world={l.world.key} />
                                                {l.has_own_login && <span className="rounded-full bg-lumora-canvas px-3 py-1 text-xs font-bold">{tr('ui.own-login')}</span>}
                                            </div>
                                        </div>
                                    </div>
                                    <div className="flex items-center justify-between border-t border-lumora-line px-5 py-3 text-sm font-bold">
                                        <span className="inline-flex items-center gap-2 text-lumora-muted"><Shield /> {tr('ui.privacy-settings')}</span>
                                        <span aria-hidden className="transition group-hover:translate-x-1">→</span>
                                    </div>
                                </Link>
                            );
                        })}
                    </div>
                )}
            </section>


            {closed.length > 0 && (
                <section className="space-y-3">
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.recently-closed')}</h2>
                    {closed.map((l) => (
                        <Card key={l.uuid} className="flex items-center justify-between gap-4 !p-4">
                            <div>
                                <p className="font-bold">{l.first_name}</p>
                                <p className="text-sm text-lumora-muted">{tr('ui.deleted-for-good-30-days-after')}</p>
                            </div>
                            <Button variant="ghost" onClick={() => restore(l.uuid)}>{tr('ui.restore')}</Button>
                        </Card>
                    ))}
                </section>
            )}
        </ParentLayout>
    );
}
