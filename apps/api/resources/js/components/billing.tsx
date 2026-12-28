import { useEffect, useRef, useState } from 'react';
import { api, messageOf, type Billing, type BillingPayment, type CheckoutRedirect, type Learner, type Plan } from '../lib/api';
import { Alert, Button, Card, Check } from './ui';

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' }) : '');
export const gatewayLabel = {
    payfast: 'PayFast (card, EFT, SnapScan, Zapper)',
    paystack: 'Card via Paystack',
    peach: 'Card via Peach Payments',
    yoco: 'Card via Yoco: pay once',
    ozow: 'Instant EFT via Ozow: pay once',
    payu: 'Card or EFT via PayU: pay once',
} as const;
const rands = (cents: number) => `R${(cents / 100).toFixed(2)}`;

/** Sends the parent to the payment page: a link, or PayFast's signed form posted for them. */
export function go(redirect: CheckoutRedirect) {
    if (redirect.method === 'GET') {
        window.location.assign(redirect.url);
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = redirect.url;
    Object.entries(redirect.fields).forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
}

/**
 * Parent portal → child → Plan. Compare plans, pay on the website, change or
 * cancel, receipts and the first-month refund. Learning progress is never
 * touched by a plan change.
 */
export function PlanTab({ learner }: { learner: Learner }) {
    const params = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
    const returning = params.get('checkout') !== null && params.get('cancelled') === null;
    const [billing, setBilling] = useState<Billing | null>(null);
    const [plans, setPlans] = useState<Plan[]>([]);
    const [chosen, setChosen] = useState<string | null>(null);
    const [gateway, setGateway] = useState<string>('');
    const [months, setMonths] = useState(1);
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string>();
    const [notice, setNotice] = useState<string | undefined>(params.get('cancelled') ? 'Payment was cancelled. Nothing was charged.' : undefined);
    const [confirming, setConfirming] = useState(returning);
    const startPlan = useRef<string | null>(null);
    const base = `/api/v1/learners/${learner.uuid}/billing`;

    async function load(): Promise<Billing | null> {
        try {
            const [b, p] = await Promise.all([api<{ data: Billing }>('GET', base), api<{ data: Plan[] }>('GET', '/api/v1/plans')]);
            setBilling(b.data);
            setPlans(p.data);
            setGateway((g) => g || b.data.gateways?.[0] || '');
            return b.data;
        } catch (e) {
            setError(messageOf(e));
            return null;
        }
    }

    // After returning from the payment page, wait for the gateway's notice (up to about 40 seconds).
    useEffect(() => {
        let tries = 0;
        let timer: ReturnType<typeof setTimeout>;
        const poll = async () => {
            const b = await load();
            if (startPlan.current === null) startPlan.current = b?.plan.key ?? null;
            if (!returning) return;
            const paid = b?.subscription?.status === 'active' && (b.payments?.length ?? 0) > 0 && b.plan.key !== 'standard';
            if (paid || tries++ > 12) {
                setConfirming(false);
                setNotice(paid ? `Payment received. ${learner.first_name} is on ${b?.plan.name} now.` : 'We are still waiting for the payment provider to confirm. This page will show the new plan once it does; you will also get a receipt.');
                window.history.replaceState({}, '', `${window.location.pathname}?tab=plan`);
                return;
            }
            timer = setTimeout(() => void poll(), 3000);
        };
        void poll();
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    async function act(key: string, method: 'POST', url: string, body?: unknown, done?: string) {
        setBusy(key);
        setError(undefined);
        setNotice(undefined);
        try {
            const res = await api<{ data: Billing }>(method, url, body);
            setBilling(res.data);
            if (done) setNotice(done);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(null);
        }
    }

    const prepaidGateway = billing?.gateway_modes?.[gateway as keyof typeof gatewayLabel] === 'prepaid';

    async function checkout(plan: string) {
        setBusy(plan);
        setError(undefined);
        try {
            const res = await api<{ data: CheckoutRedirect }>('POST', `${base}/checkout`, { plan, gateway, ...(prepaidGateway ? { months } : {}) });
            go(res.data);
        } catch (e) {
            setError(messageOf(e));
            setBusy(null);
        }
    }

    async function updateCard() {
        setBusy('card');
        setError(undefined);
        try {
            go((await api<{ data: CheckoutRedirect }>('POST', `${base}/card`)).data);
        } catch (e) {
            setError(messageOf(e));
            setBusy(null);
        }
    }

    if (!billing) return <Card>{error ? <Alert tone="error">{error}</Alert> : <p className="text-lumora-muted">Loading…</p>}</Card>;

    const sub = billing.subscription;
    const current = billing.plan;
    const fromStore = sub && (sub.source === 'apple' || sub.source === 'google');
    const granted = sub?.source === 'hq_grant';
    const rank = (key: string) => plans.findIndex((p) => p.key === key);

    return (
        <div className="space-y-6">
            {confirming && <Alert tone="info">Confirming your payment with the payment provider…</Alert>}
            {notice && <Alert tone="success">{notice}</Alert>}
            {error && <Alert tone="error">{error}</Alert>}

            <Card className="space-y-2">
                <p className="text-sm font-bold uppercase tracking-wide text-lumora-muted">Current plan</p>
                <p className="font-display text-3xl font-extrabold">{current.name}{!current.is_free && current.price_display ? <span className="ml-2 text-lg font-bold text-lumora-muted">{current.price_display} a month</span> : null}</p>
                {sub?.status === 'active' && sub.renews && !granted && <p className="text-sm text-lumora-muted">Renews on {day(sub.period_end)}.{sub.downgrade_to ? ` Moves to ${sub.downgrade_to} from then.` : ''}</p>}
                {sub?.status === 'active' && sub.prepaid && <p className="text-sm text-lumora-muted">Paid until {day(sub.period_end)}. It does not renew by itself: add months below to keep it going. We remind you a week before.</p>}
                {sub?.status === 'cancelled' && <p className="text-sm text-lumora-muted">Cancelled. {learner.first_name} keeps {current.name} until {day(sub.period_end)}, then moves to Standard.</p>}
                {sub?.status === 'past_due' && <Alert tone="warning">The last payment did not go through. {learner.first_name} keeps {current.name} until {day(sub.grace_until)}. Update your card and the payment is tried again.</Alert>}
                {sub?.source === 'web' && !sub.prepaid && !sub.family && (sub.status === 'active' || sub.status === 'past_due') && (
                    <Button variant={sub.status === 'past_due' ? 'primary' : 'ghost'} loading={busy === 'card'} onClick={() => void updateCard()}>Update card</Button>
                )}
                {granted && <p className="text-sm text-lumora-muted">Given by Lumora{sub?.grant_reason ? ` (${sub.grant_reason})` : ''}{sub?.period_end ? ` until ${day(sub.period_end)}` : ''}.</p>}
                {sub?.family && <Alert tone="info">{learner.first_name} is on your family plan ({sub.family.seats} children). Change it under Family plan on your home page.</Alert>}
                {fromStore && <Alert tone="info">This plan was bought in the {sub?.source === 'apple' ? 'App Store' : 'Google Play'} app. Change or cancel it there.</Alert>}
                {billing.pending_price && <Alert tone="warning">From {day(billing.pending_price.from)}, {current.name} costs {billing.pending_price.display} a month.</Alert>}
                <p className="text-sm text-lumora-muted">Changing plan never removes {learner.first_name}'s progress, badges or avatar items.</p>
            </Card>

            <div className={`grid gap-4 lg:grid-cols-3 ${sub?.family ? 'hidden' : ''}`}>
                {plans.map((plan) => {
                    const isCurrent = plan.key === current.key;
                    const up = rank(plan.key) > rank(current.key);
                    return (
                        <Card key={plan.key} className={`flex flex-col gap-4 ${isCurrent ? 'ring-2 ring-lumora-coral' : ''}`}>
                            <div>
                                <p className="font-display text-2xl font-extrabold">{plan.name}</p>
                                <p className="text-sm text-lumora-muted">{plan.description}</p>
                                <p className="mt-2 font-display text-xl font-extrabold">{plan.is_free ? 'Free' : `${plan.price_display} / month`}</p>
                            </div>
                            <ul className="flex-1 space-y-2 text-sm">
                                {plan.features.map((f) => {
                                    const included = f.value !== false && f.value !== 0;
                                    return (
                                        <li key={f.key} className={`flex items-start gap-2 ${included ? '' : 'text-lumora-muted'}`}>
                                            {included ? <span className="mt-0.5 text-[#12B76A]"><Check size={16} /></span> : <span aria-hidden className="mt-0.5 w-4 text-center font-bold">–</span>}
                                            <span>{f.label}: {included ? <strong>{f.display}</strong> : f.display.toLowerCase()}</span>
                                        </li>
                                    );
                                })}
                            </ul>
                            {isCurrent && sub?.prepaid && sub.status === 'active' ? (
                                <PrepaidExtend billing={billing} plan={plan} busy={busy === plan.key} onPay={(g, m) => { setGateway(g); setMonths(m); void (async () => {
                                    setBusy(plan.key); setError(undefined);
                                    try { go((await api<{ data: CheckoutRedirect }>('POST', `${base}/checkout`, { plan: plan.key, gateway: g, months: m })).data); } catch (e) { setError(messageOf(e)); setBusy(null); }
                                })(); }} />
                            ) : isCurrent ? (
                                <p className="rounded-xl bg-lumora-canvas py-2.5 text-center font-display text-sm font-extrabold">Current plan</p>
                            ) : fromStore || granted ? null : up ? (
                                chosen === plan.key ? (
                                    <div className="space-y-3">
                                        {(billing.gateways ?? []).length === 0 ? <Alert tone="warning">Payments are not switched on yet. Please try again soon.</Alert> : (
                                            <fieldset className="space-y-2">
                                                <legend className="text-sm font-bold">Pay with</legend>
                                                {(billing.gateways ?? []).map((g) => (
                                                    <label key={g} className="flex items-center gap-2 text-sm">
                                                        <input type="radio" name={`gw-${plan.key}`} checked={gateway === g} onChange={() => setGateway(g)} /> {gatewayLabel[g]}
                                                    </label>
                                                ))}
                                            </fieldset>
                                        )}
                                        {prepaidGateway && <MonthsPicker months={months} options={billing.prepaid_months ?? [1, 3, 12]} onChange={setMonths} name={`m-${plan.key}`} />}
                                        <Button block loading={busy === plan.key} disabled={!gateway} onClick={() => void checkout(plan.key)}>
                                            {prepaidGateway ? `Pay ${rands((plan.price_cents ?? 0) * months)} for ${months} ${months === 1 ? 'month' : 'months'}` : `Pay ${plan.price_display} and start now`}
                                        </Button>
                                        <p className="text-xs text-lumora-muted">{prepaidGateway ? 'Paid once: nothing renews by itself, and we remind you before it ends.' : 'Monthly, cancel any time.'} {sub && !current.is_free ? `Unused days on ${current.name} are refunded.` : 'Full refund within the first 7 days if it is not for you.'}</p>
                                    </div>
                                ) : <Button block onClick={() => setChosen(plan.key)}>Choose {plan.name}</Button>
                            ) : plan.is_free ? (
                                sub?.renews ? <Button block variant="ghost" loading={busy === 'cancel'} onClick={() => { if (window.confirm(`Cancel ${current.name}? ${learner.first_name} keeps it until ${day(sub.period_end)}.`)) void act('cancel', 'POST', `${base}/cancel`, undefined, 'Plan cancelled. No more payments will be taken.'); }}>Cancel {current.name}</Button> : null
                            ) : sub?.renews && !sub.downgrade_to ? (
                                <Button block variant="ghost" loading={busy === plan.key} onClick={() => void act(plan.key, 'POST', `${base}/change`, { plan: plan.key }, `${learner.first_name} moves to ${plan.name} from ${day(sub.period_end)}.`)}>Change from next month</Button>
                            ) : null}
                        </Card>
                    );
                })}
            </div>

            <Receipts payments={billing.payments ?? []} base={base} busy={busy} onRefund={(p) => {
                if (window.confirm(`Refund ${p.amount_display}? ${learner.first_name} goes back to Standard straight away.`)) {
                    void act(`refund-${p.id}`, 'POST', `${base}/payments/${p.id}/refund`, {}, 'Refund sent. It can take a few working days to reach your account.');
                }
            }} />
        </div>
    );
}

function Receipts({ payments, base, busy, onRefund }: { payments: BillingPayment[]; base: string; busy: string | null; onRefund: (p: BillingPayment) => void }) {
    if (payments.length === 0) return null;
    return (
        <Card className="space-y-3">
            <h2 className="font-display text-xl font-extrabold">Payments and receipts</h2>
            <ul className="divide-y divide-lumora-line">
                {payments.map((p) => (
                    <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <div>
                            <p className="font-bold">{p.amount_display} · {day(p.paid_at)}</p>
                            <p className="text-lumora-muted">{p.receipt_number}{p.refunded_display ? ` · ${p.refunded_display} refunded` : ''}</p>
                        </div>
                        <div className="flex gap-4">
                            <a className="font-bold underline" href={`${base}/payments/${p.id}/receipt`}>Download receipt</a>
                            {p.refundable && <button type="button" className="font-bold text-red-700 underline disabled:opacity-50" disabled={busy === `refund-${p.id}`} onClick={() => onRefund(p)}>Refund</button>}
                        </div>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function MonthsPicker({ months, options, onChange, name }: { months: number; options: number[]; onChange: (m: number) => void; name: string }) {
    return (
        <fieldset className="flex flex-wrap gap-2">
            <legend className="mb-1 w-full text-sm font-bold">How many months?</legend>
            {options.map((m) => (
                <label key={m} className={`cursor-pointer rounded-full px-3 py-1.5 text-sm font-bold ring-1 ${months === m ? 'bg-lumora-charcoal text-white ring-lumora-charcoal' : 'ring-lumora-line'}`}>
                    <input type="radio" className="sr-only" name={name} checked={months === m} onChange={() => onChange(m)} /> {m} {m === 1 ? 'month' : 'months'}
                </label>
            ))}
        </fieldset>
    );
}

/** Current prepaid plan (Sprint 6E): add months with a pay-once method; they start when the paid time ends. */
function PrepaidExtend({ billing, plan, busy, onPay }: { billing: Billing; plan: Plan; busy: boolean; onPay: (gateway: string, months: number) => void }) {
    const prepaid = (billing.gateways ?? []).filter((g) => billing.gateway_modes?.[g] === 'prepaid');
    const [gateway, setGateway] = useState(prepaid[0] ?? '');
    const [months, setMonths] = useState(3);
    if (prepaid.length === 0) return <p className="rounded-xl bg-lumora-canvas py-2.5 text-center font-display text-sm font-extrabold">Current plan</p>;
    return (
        <div className="space-y-3">
            <p className="text-sm font-bold">Add more months</p>
            <fieldset className="space-y-2">
                <legend className="sr-only">Pay with</legend>
                {prepaid.map((g) => <label key={g} className="flex items-center gap-2 text-sm"><input type="radio" name="extend-gw" checked={gateway === g} onChange={() => setGateway(g)} /> {gatewayLabel[g]}</label>)}
            </fieldset>
            <MonthsPicker months={months} options={billing.prepaid_months ?? [1, 3, 12]} onChange={setMonths} name="extend-m" />
            <Button block loading={busy} disabled={!gateway} onClick={() => onPay(gateway, months)}>Pay {rands((plan.price_cents ?? 0) * months)} for {months} more {months === 1 ? 'month' : 'months'}</Button>
        </div>
    );
}
