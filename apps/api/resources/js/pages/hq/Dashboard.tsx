import { worlds, type WorldKey } from '@lumora/tokens';
import HqLayout from '../../components/HqLayout';
import { Card } from '../../components/ui';

interface Stats {
    parents_today: number;
    parents_total: number;
    learners_total: number;
    learners_by_world: Record<WorldKey, number>;
    messages_24h: number;
    delivery_rate: number | null;
}

/** HQ dashboard v0: sign-ups, learners by world, message delivery. Insights v1 arrives in Sprint 11. */
export default function Dashboard({ stats }: { stats: Stats }) {
    const total = Math.max(1, stats.learners_total);
    return (
        <HqLayout title="Dashboard">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Stat label="Parents signed up today" value={stats.parents_today} />
                <Stat label="Parents" value={stats.parents_total} />
                <Stat label="Learners" value={stats.learners_total} />
                <Stat label="Message delivery (24 h)" value={stats.delivery_rate === null ? '—' : `${stats.delivery_rate}%`} note={`${stats.messages_24h} messages`} />
            </div>
            <Card className="mt-6">
                <h2 className="font-display text-lg font-extrabold">Learners by world</h2>
                <div className="mt-4 flex h-4 overflow-hidden rounded-full bg-lumora-canvas" role="img" aria-label="Learners by age world">
                    {(Object.keys(stats.learners_by_world) as WorldKey[]).map((k) => (
                        <div key={k} style={{ width: `${(stats.learners_by_world[k] / total) * 100}%`, background: worlds[k].colors.accent }} />
                    ))}
                </div>
                <dl className="mt-4 grid gap-3 sm:grid-cols-3">
                    {(Object.keys(stats.learners_by_world) as WorldKey[]).map((k) => (
                        <div key={k} className="flex items-center gap-3">
                            <i className="h-3 w-3 rounded-full" style={{ background: worlds[k].colors.accent }} />
                            <dt className="text-sm text-lumora-muted">{worlds[k].band}</dt>
                            <dd className="ml-auto font-display font-extrabold">{stats.learners_by_world[k]}</dd>
                        </div>
                    ))}
                </dl>
            </Card>
        </HqLayout>
    );
}

function Stat({ label, value, note }: { label: string; value: number | string; note?: string }) {
    return (
        <Card>
            <p className="text-sm font-bold text-lumora-muted">{label}</p>
            <p className="mt-2 font-display text-4xl font-extrabold tracking-tight">{value}</p>
            {note && <p className="mt-1 text-sm text-lumora-muted">{note}</p>}
        </Card>
    );
}
