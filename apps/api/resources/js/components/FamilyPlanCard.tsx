import { useEffect, useState } from 'react';
import { api, messageOf, type CheckoutRedirect, type FamilyPlanView } from '../lib/api';
import { tr } from '../lib/i18n';
import { gatewayLabel, go } from './billing';
import { Alert, Button, Card, Select } from './ui';

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' }) : '');
const rands = (cents: number) => `R${(cents / 100).toFixed(2)}`;

/**
 * Parent home → Family plan (Sprint 23B). Buy a plan for 2 or 3 children,
 * change who is on it within the places paid for, or cancel. Children keep
 * their own plan until the family payment succeeds.
 */
export function FamilyPlanCard() {
    const [data, setData] = useState<FamilyPlanView | null>(null);
    const [picked, setPicked] = useState<string[]>([]);
    const [offer, setOffer] = useState('');
    const [gateway, setGateway] = useState('');
    const [months, setMonths] = useState(1);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const take = (d: FamilyPlanView) => {
        setData(d);
        setPicked(d.children.filter((c) => c.on_plan).map((c) => c.uuid));
        setOffer((o) => o || d.offers[0]?.plan || '');
        setGateway((g) => g || d.gateways?.[0] || '');
    };
    useEffect(() => { api<{ data: FamilyPlanView }>('GET', '/api/v1/family-plan').then((r) => take(r.data)).catch((e) => setError(messageOf(e))); }, []);
    if (!data || (data.offers.length === 0 && !data.plan)) return null;

    const run = async (fn: () => Promise<void>) => { setBusy(true); setError(null); setNotice(null); try { await fn(); } catch (e) { setError(messageOf(e)); } finally { setBusy(false); } };
    const toggle = (uuid: string) => setPicked(picked.includes(uuid) ? picked.filter((u) => u !== uuid) : [...picked, uuid]);
    const plan = data.plan;
    const seats = plan?.seats ?? 3;
    const chosen = data.offers.find((o) => o.plan === offer);
    const price = chosen?.prices?.[String(picked.length)] ?? null;
    const changed = plan !== null && [...picked].sort().join() !== data.children.filter((c) => c.on_plan).map((c) => c.uuid).sort().join();

    return (
        <Card className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 className="font-display text-2xl font-extrabold">👨‍👩‍👧 {tr('fam.title')}</h2>
                    <p className="text-sm text-lumora-muted">{tr('fam.intro')}</p>
                </div>
                {plan && (
                    <div className="text-right">
                        <p className="font-bold">{tr('fam.on', { plan: plan.plan_name, seats: plan.seats })}{plan.price_display ? ` · ${plan.price_display}` : ''}</p>
                        <p className="text-sm text-lumora-muted">{plan.renews ? tr('fam.renews', { date: day(plan.period_end) }) : tr('fam.ends', { date: day(plan.period_end) })}</p>
                    </div>
                )}
            </div>
            {error && <Alert tone="error">{error}</Alert>}
            {notice && <Alert tone="success">{notice}</Alert>}
            <fieldset className="space-y-2">
                <legend className="font-bold">{plan ? tr('fam.who') : tr('fam.choose')}{plan ? ` · ${tr('fam.seats', { n: picked.length, seats })}` : ''}</legend>
                <div className="grid gap-2 sm:grid-cols-3">
                    {data.children.map((c) => {
                        const on = picked.includes(c.uuid);
                        const full = !on && picked.length >= seats;
                        return (
                            <label key={c.uuid} className={`flex cursor-pointer flex-col gap-1 rounded-2xl border-2 p-3 ${on ? 'border-lumora-ink bg-amber-50' : 'border-lumora-line'} ${c.blocked || full ? 'opacity-60' : ''}`}>
                                <span className="flex items-center gap-2 font-bold"><input type="checkbox" checked={on} disabled={!!c.blocked || full || busy} onChange={() => toggle(c.uuid)} />{c.first_name}</span>
                                {c.blocked && <span className="text-xs">{c.blocked}</span>}
                                {!c.blocked && c.own_plan && on && <span className="text-xs text-lumora-muted">{tr('fam.ownPlan', { plan: c.own_plan })}</span>}
                            </label>
                        );
                    })}
                </div>
            </fieldset>
            {plan ? (
                <div className="flex flex-wrap items-center gap-3">
                    <Button disabled={!changed || picked.length < 1 || busy} onClick={() => run(async () => { take((await api<{ data: FamilyPlanView }>('PUT', '/api/v1/family-plan/members', { children: picked })).data); setNotice(tr('fam.saved')); })}>{tr('fam.save')}</Button>
                    {plan.renews && <button type="button" className="text-sm font-bold underline" disabled={busy} onClick={() => { if (window.confirm(tr('fam.cancelConfirm'))) void run(async () => take((await api<{ data: FamilyPlanView }>('POST', '/api/v1/family-plan/cancel')).data)); }}>{tr('fam.cancel')}</button>}
                </div>
            ) : (
                <div className="flex flex-wrap items-end gap-3">
                    <label className="text-sm font-bold">{tr('fam.title')}
                        <Select value={offer} onChange={(e) => setOffer(e.target.value)} className="mt-1">
                            {data.offers.map((o) => <option key={o.plan} value={o.plan}>{o.name}{o.prices ? ` (${Object.entries(o.prices).map(([n, c]) => `${n}: ${rands(c)}`).join(' · ')})` : ''}</option>)}
                        </Select>
                    </label>
                    <label className="text-sm font-bold">{tr('fam.pay')}
                        <Select value={gateway} onChange={(e) => setGateway(e.target.value)} className="mt-1">
                            {(data.gateways ?? []).map((g) => <option key={g} value={g}>{gatewayLabel[g as keyof typeof gatewayLabel] ?? g}</option>)}
                        </Select>
                    </label>
                    {data.gateway_modes?.[gateway] === 'prepaid' && (
                        <label className="text-sm font-bold">{tr('fam.months')}
                            <Select value={months} onChange={(e) => setMonths(Number(e.target.value))} className="mt-1">{(data.prepaid_months ?? [1]).map((m) => <option key={m} value={m}>{m}</option>)}</Select>
                        </label>
                    )}
                    <Button disabled={price === null || !gateway || busy} onClick={() => run(async () => go((await api<{ data: CheckoutRedirect }>('POST', '/api/v1/family-plan/checkout', { plan: offer, children: picked, gateway, months: data.gateway_modes?.[gateway] === 'prepaid' ? months : 1 })).data))}>
                        {tr('fam.buy')}{price !== null ? ` · ${tr('fam.price', { price: rands(price * (data.gateway_modes?.[gateway] === 'prepaid' ? months : 1)) })}` : ''}
                    </Button>
                </div>
            )}
        </Card>
    );
}
