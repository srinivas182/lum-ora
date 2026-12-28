import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Alert, Button, Card, Select, TextInput } from '../../components/ui';

type Funnel = { signups: number; child: number; onboarded: number; active_week1: number; paid: number };
interface CampaignRow { uuid: string; code: string; name: string; source: string; reward_plan: string | null; reward_days: number; starts_on: string | null; ends_on: string | null; max_uses: number | null; status: string; open: boolean; link: string; funnel: Funnel; rewarded: number }
interface Props { canEdit: boolean; campaigns: CampaignRow[]; referrals: { codes: number; joined: number; rewarded: number; void: number; funnel: Funnel; reward: string }; sources: string[] }

const STEPS: [keyof Funnel, string][] = [['signups', 'Sign-ups'], ['child', 'Child added'], ['onboarded', 'Onboarded'], ['active_week1', 'Active in week 1'], ['paid', 'First payment']];

/** A funnel as bars, each step as a share of sign-ups. */
export function FunnelBars({ f }: { f: Funnel }) {
    return (
        <div className="space-y-1">
            {STEPS.map(([k, label]) => (
                <div key={k} className="grid grid-cols-[9rem_1fr_3rem] items-center gap-2 text-sm">
                    <span>{label}</span>
                    <span className="h-3 overflow-hidden rounded-full bg-lumora-canvas"><span className="block h-3 rounded-full bg-amber-400" style={{ width: `${f.signups ? Math.round((f[k] / f.signups) * 100) : 0}%` }} /></span>
                    <span className="text-right font-bold">{f[k]}</span>
                </div>
            ))}
        </div>
    );
}

/** HQ → Growth (Sprint 24B): referral totals and campaigns with their funnels. Counts only. */
export default function Growth({ canEdit, campaigns, referrals, sources }: Props) {
    const { flash, errors } = usePage<{ flash?: { status?: string }; errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<Partial<CampaignRow> | null>(null);
    return (
        <HqLayout title="Growth">
            <div className="max-w-6xl space-y-5">
                {flash?.status && <Alert tone="success">{flash.status}</Alert>}
                {Object.keys(errors ?? {}).length > 0 && <Alert tone="error">{Object.values(errors).join(' ')}</Alert>}
                <Card className="space-y-3">
                    <h2 className="font-display text-xl font-extrabold">Parent referrals</h2>
                    <p className="text-sm text-lumora-muted">{referrals.reward} Referrers only ever see counts.</p>
                    <div className="grid gap-3 sm:grid-cols-4">
                        {[['Codes shared', referrals.codes], ['Families joined', referrals.joined], ['Rewarded', referrals.rewarded], ['Not rewarded (fair use)', referrals.void]].map(([l, v]) => (
                            <div key={String(l)} className="rounded-2xl bg-lumora-canvas p-3"><p className="text-xs font-bold uppercase text-lumora-muted">{l}</p><p className="font-display text-2xl font-extrabold">{v}</p></div>
                        ))}
                    </div>
                    <FunnelBars f={referrals.funnel} />
                </Card>
                <div className="flex items-center justify-between">
                    <h2 className="font-display text-2xl font-extrabold">Campaigns</h2>
                    {canEdit && <Button onClick={() => setEditing({ status: 'active', source: 'radio', reward_plan: null, reward_days: 0 })}>New campaign</Button>}
                </div>
                {editing && <CampaignForm c={editing} sources={sources} onClose={() => setEditing(null)} />}
                {campaigns.length === 0 && <Card><p className="text-sm text-lumora-muted">No campaigns yet.</p></Card>}
                {campaigns.map((c) => (
                    <Card key={c.uuid} className="space-y-3">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 className="font-display text-xl font-extrabold">{c.code} <span className={`ml-1 rounded-full px-2 py-0.5 align-middle text-xs font-bold ${c.open ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100'}`}>{c.open ? 'open' : c.status === 'active' ? 'closed (dates or cap)' : c.status}</span></h3>
                                <p className="text-sm text-lumora-muted">{c.name} · {c.source} · {c.reward_plan ? `${c.reward_days} days of ${c.reward_plan}` : 'tracking only'}{c.max_uses ? ` · cap ${c.max_uses}` : ''}{c.starts_on || c.ends_on ? ` · ${c.starts_on ?? '…'} to ${c.ends_on ?? '…'}` : ''}</p>
                                <p className="mt-1 text-sm"><code className="rounded bg-lumora-canvas px-2 py-0.5">{c.link}</code></p>
                            </div>
                            {canEdit && <button type="button" className="text-sm font-bold underline" onClick={() => setEditing(c)}>Edit</button>}
                        </div>
                        <FunnelBars f={c.funnel} />
                    </Card>
                ))}
            </div>
        </HqLayout>
    );
}

function CampaignForm({ c, sources, onClose }: { c: Partial<CampaignRow>; sources: string[]; onClose: () => void }) {
    const [f, setF] = useState({ code: c.code ?? '', name: c.name ?? '', source: c.source ?? 'radio', reward_plan: c.reward_plan ?? '', reward_days: c.reward_days ?? 0, starts_on: c.starts_on ?? '', ends_on: c.ends_on ?? '', max_uses: c.max_uses ?? '', status: c.status ?? 'active' });
    const save = () => router.visit(c.uuid ? `/hq/growth/campaigns/${c.uuid}` : '/hq/growth/campaigns', {
        method: c.uuid ? 'put' : 'post', preserveScroll: true, onSuccess: onClose,
        data: { ...f, reward_plan: f.reward_plan || null, reward_days: f.reward_plan ? Number(f.reward_days) : null, max_uses: f.max_uses === '' ? null : Number(f.max_uses), starts_on: f.starts_on || null, ends_on: f.ends_on || null },
    });
    const field = (label: string, el: React.ReactNode) => <label className="block text-sm font-bold">{label}<div className="mt-1">{el}</div></label>;
    return (
        <Card className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-3">
                {field('Code (letters, numbers, dashes)', <TextInput value={f.code} maxLength={24} onChange={(e) => setF({ ...f, code: e.target.value.toUpperCase() })} />)}
                {field('Name', <TextInput value={f.name} maxLength={120} onChange={(e) => setF({ ...f, name: e.target.value })} />)}
                {field('Source', <Select value={f.source} onChange={(e) => setF({ ...f, source: e.target.value })}>{sources.map((s) => <option key={s}>{s}</option>)}</Select>)}
                {field('Reward for the new family', <Select value={f.reward_plan} onChange={(e) => setF({ ...f, reward_plan: e.target.value })}><option value="">None (tracking only)</option><option value="premium">Premium</option><option value="platinum">Platinum</option></Select>)}
                {f.reward_plan && field('Free days', <TextInput type="number" min={1} max={365} value={f.reward_days} onChange={(e) => setF({ ...f, reward_days: Number(e.target.value) })} />)}
                {field('Cap on families (blank = none)', <TextInput type="number" min={1} value={f.max_uses} onChange={(e) => setF({ ...f, max_uses: e.target.value })} />)}
                {field('Starts', <TextInput type="date" value={f.starts_on} onChange={(e) => setF({ ...f, starts_on: e.target.value })} />)}
                {field('Ends', <TextInput type="date" value={f.ends_on} onChange={(e) => setF({ ...f, ends_on: e.target.value })} />)}
                {field('Status', <Select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })}><option value="active">Active</option><option value="paused">Paused</option><option value="ended">Ended</option></Select>)}
            </div>
            <p className="text-xs text-lumora-muted">The reward is a plan grant for one child after the family’s first payment; a refunded first payment takes it back.</p>
            <div className="flex gap-3"><Button disabled={f.code.length < 4 || !f.name} onClick={save}>Save campaign</Button><button type="button" className="text-sm underline" onClick={onClose}>Cancel</button></div>
        </Card>
    );
}
