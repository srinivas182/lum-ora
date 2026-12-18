import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { Alert, Button, Card, TextInput } from '../../components/ui';

interface Result {
    found: boolean;
    parent?: { name: string; email: string | null; phone: string | null; joined: string | null; last_login: string | null; status: string };
    learners?: {
        uuid: string; first_name: string; age: number; world: string; has_own_login: boolean; closed: boolean;
        plan: { plan_name: string; source: string; ends_at: string | null; renews_at: string | null } | null;
        grants: { id: number; plan: string; until: string | null; reason: string | null }[];
    }[];
}

/** Support lookup by the parent's phone or email. Every lookup is audited. */
export default function Families({ q, result, paidPlans, awardItems = [] }: { q: string; result: Result | null; paidPlans: { key: string; name: string }[]; awardItems?: { key: string; name: string }[] }) {
    const [query, setQuery] = useState(q);
    return (
        <HqLayout title="Families">
            <Card className="max-w-3xl">
                <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); router.get('/hq/families', { q: query }, { preserveState: true }); }}>
                    <TextInput aria-label="Parent phone or email" placeholder="Parent’s mobile number or email" value={query} onChange={(e) => setQuery(e.target.value)} />
                    <Button type="submit" variant="dark">Look up</Button>
                </form>
                <p className="mt-2 text-sm text-lumora-muted">Lookups are recorded in the audit log. Contact details are masked; private chats and payments are never shown.</p>
            </Card>

            {result && !result.found && <div className="mt-6 max-w-3xl"><Alert tone="info">No parent account matches that number or email.</Alert></div>}
            {result?.found && result.parent && (
                <Card className="mt-6 max-w-3xl space-y-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 className="font-display text-2xl font-extrabold">{result.parent.name}</h2>
                            <p className="text-sm text-lumora-muted">{[result.parent.phone, result.parent.email].filter(Boolean).join(' · ')}</p>
                        </div>
                        <StatusPill tone={result.parent.status === 'active' ? 'green' : 'grey'}>{result.parent.status}</StatusPill>
                    </div>
                    <dl className="grid grid-cols-2 gap-3 text-sm">
                        <div><dt className="text-lumora-muted">Joined</dt><dd className="font-bold">{result.parent.joined}</dd></div>
                        <div><dt className="text-lumora-muted">Last sign-in</dt><dd className="font-bold">{result.parent.last_login ? new Date(result.parent.last_login).toLocaleString('en-ZA') : 'Never'}</dd></div>
                    </dl>
                    <table className="w-full text-left text-sm">
                        <thead className="text-lumora-muted"><tr><th className="py-2">Child</th><th>Age</th><th>World</th><th>Login</th><th>Plan</th><th /></tr></thead>
                        <tbody>
                            {result.learners?.map((l, i) => (
                                <tr key={i} className="border-t border-lumora-line">
                                    <td className="py-2 font-bold">{l.first_name}</td>
                                    <td>{l.age}</td>
                                    <td>{l.world}</td>
                                    <td>{l.has_own_login ? 'Own login' : 'Parent device'}</td>
                                    <td>{l.plan ? <>{l.plan.plan_name}{l.plan.source === 'hq_grant' ? ' (granted)' : ''}</> : '—'}</td>
                                    <td>{l.closed && <StatusPill tone="red">Closed</StatusPill>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {result.learners?.filter((l) => !l.closed).map((l) => <GrantRow key={l.uuid} learner={l} plans={paidPlans} items={awardItems} />)}
                </Card>
            )}
        </HqLayout>
    );
}

/** Give a learner a paid plan for a set time (pilots, goodwill). Audited with the reason. */
function GrantRow({ learner, plans, items }: { learner: NonNullable<Result['learners']>[number]; plans: { key: string; name: string }[]; items: { key: string; name: string }[] }) {
    const form = useForm({ plan: plans[0]?.key ?? 'premium', days: '30', reason: '' });
    const award = useForm({ item: items[0]?.key ?? '', reason: '' });
    return (
        <div className="space-y-3 rounded-2xl bg-lumora-canvas p-4">
            <p className="text-sm font-bold">Grant a plan to {learner.first_name}</p>
            {learner.grants.map((g) => (
                <div key={g.id} className="flex items-center justify-between text-sm">
                    <span>{g.plan} until {g.until} · {g.reason}</span>
                    <button type="button" className="font-bold underline" onClick={() => router.delete(`/hq/grants/${g.id}`, { preserveScroll: true, preserveState: true })}>Revoke</button>
                </div>
            ))}
            <form className="flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/learners/${learner.uuid}/grants`, { preserveScroll: true, preserveState: true, onSuccess: () => form.reset('reason') }); }}>
                <select aria-label="Plan" className="rounded-xl bg-white px-3 py-2 ring-1 ring-lumora-line" value={form.data.plan} onChange={(e) => form.setData('plan', e.target.value)}>
                    {plans.map((p) => <option key={p.key} value={p.key}>{p.name}</option>)}
                </select>
                <input aria-label="Days" type="number" min={1} max={365} className="w-24 rounded-xl bg-white px-3 py-2 ring-1 ring-lumora-line" value={form.data.days} onChange={(e) => form.setData('days', e.target.value)} />
                <input aria-label="Reason" placeholder="Reason (e.g. school pilot)" className="min-w-48 flex-1 rounded-xl bg-white px-3 py-2 ring-1 ring-lumora-line" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                <Button type="submit" variant="dark" loading={form.processing}>Grant</Button>
            </form>
            {items.length > 0 && (
                <form className="flex flex-wrap gap-2 border-t border-lumora-line pt-3" onSubmit={(e) => { e.preventDefault(); award.post(`/hq/learners/${learner.uuid}/avatar-items`, { preserveScroll: true, preserveState: true, onSuccess: () => award.reset('reason') }); }}>
                    <span className="w-full text-sm font-bold">Award an avatar item</span>
                    <select aria-label="Avatar item" className="rounded-xl bg-white px-3 py-2 ring-1 ring-lumora-line" value={award.data.item} onChange={(e) => award.setData('item', e.target.value)}>
                        {items.map((i) => <option key={i.key} value={i.key}>{i.name}</option>)}
                    </select>
                    <input aria-label="Award reason" placeholder="Reason (e.g. maths week winner)" className="min-w-48 flex-1 rounded-xl bg-white px-3 py-2 ring-1 ring-lumora-line" value={award.data.reason} onChange={(e) => award.setData('reason', e.target.value)} />
                    <Button type="submit" variant="dark" loading={award.processing}>Award</Button>
                </form>
            )}
        </div>
    );
}
