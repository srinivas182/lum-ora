import { useForm } from '@inertiajs/react';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { Alert, Button, Card, Field, TextInput, Toggle } from '../../components/ui';

interface Feature { key: string; label: string; type: 'bool' | 'limit'; unit?: string; from_sprint?: number }
interface PlanRow {
    id: number; key: string; name: string; description: string; price_cents: number; is_free: boolean; active: boolean;
    entitlements: Record<string, boolean | number | null>; apple_product_id: string | null; google_product_id: string | null; family: { '2': number | null; '3': number | null };
    pending: { price: string; from: string } | null; subscribers: number;
}

/** HQ → Plans: prices, descriptions and what each plan includes. Every change is audited. */
export default function Plans({ plans, features }: { plans: PlanRow[]; features: Feature[] }) {
    return (
        <HqLayout title="Plans">
            <p className="mb-5 max-w-3xl text-sm text-lumora-muted">
                A new price applies to new subscriptions immediately. Existing subscribers keep their price for the notice period in HQ → Settings and are told before it changes. Feature changes apply to everyone on the plan at once.
            </p>
            <div className="grid gap-6 xl:grid-cols-3">
                {plans.map((plan) => <PlanCard key={plan.id} plan={plan} features={features} />)}
            </div>
        </HqLayout>
    );
}

function PlanCard({ plan, features }: { plan: PlanRow; features: Feature[] }) {
    const form = useForm({
        name: plan.name,
        description: plan.description,
        price_rand: (plan.price_cents / 100).toFixed(2),
        active: plan.active,
        entitlements: plan.entitlements as Record<string, boolean | number | null>,
        apple_product_id: plan.apple_product_id ?? '',
        family2_rand: plan.family['2'] ? (plan.family['2'] / 100).toFixed(2) : '',
        family3_rand: plan.family['3'] ? (plan.family['3'] / 100).toFixed(2) : '',
        google_product_id: plan.google_product_id ?? '',
    });
    const setFeature = (key: string, value: boolean | number | null) => form.setData('entitlements', { ...form.data.entitlements, [key]: value });

    return (
        <Card className="flex flex-col gap-5">
            <div className="flex items-start justify-between">
                <div>
                    <p className="font-display text-2xl font-extrabold">{plan.name}</p>
                    <p className="text-sm text-lumora-muted">{plan.subscribers} active subscribers</p>
                </div>
                {plan.active ? <StatusPill tone="green">On sale</StatusPill> : <StatusPill tone="grey">Hidden</StatusPill>}
            </div>
            {plan.pending && <Alert tone="warning">Existing subscribers move to {plan.pending.price} on {plan.pending.from}.</Alert>}

            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.put(`/hq/plans/${plan.id}`, { preserveScroll: true }); }}>
                <Field label="Name" htmlFor={`${plan.key}-name`} error={form.errors.name}>
                    <TextInput id={`${plan.key}-name`} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                </Field>
                <Field label="Description" htmlFor={`${plan.key}-desc`} error={form.errors.description}>
                    <TextInput id={`${plan.key}-desc`} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                </Field>
                <Field label="Price per month (R, VAT incl.)" htmlFor={`${plan.key}-price`} error={(form.errors as Record<string, string | undefined>).price_cents ?? form.errors.price_rand} hint={plan.is_free ? 'Standard is always free.' : undefined}>
                    <TextInput id={`${plan.key}-price`} type="number" step="0.01" min="0" disabled={plan.is_free} value={form.data.price_rand} onChange={(e) => form.setData('price_rand', e.target.value)} className="max-w-40" />
                </Field>
                {!plan.is_free && (
                    <div className="flex flex-wrap gap-3">
                        <Field label="Family plan, 2 children (R/month)" htmlFor={`${plan.key}-f2`} error={form.errors.family2_rand} hint="Blank = no family plan. Applies to new family plans.">
                            <TextInput id={`${plan.key}-f2`} type="number" step="0.01" min="1" value={form.data.family2_rand} onChange={(e) => form.setData('family2_rand', e.target.value)} className="max-w-40" />
                        </Field>
                        <Field label="Family plan, 3 children (R/month)" htmlFor={`${plan.key}-f3`} error={form.errors.family3_rand}>
                            <TextInput id={`${plan.key}-f3`} type="number" step="0.01" min="1" value={form.data.family3_rand} onChange={(e) => form.setData('family3_rand', e.target.value)} className="max-w-40" />
                        </Field>
                    </div>
                )}

                <div className="space-y-2 rounded-2xl bg-lumora-canvas p-4">
                    <p className="text-sm font-bold">What’s included</p>
                    {features.map((f) => {
                        const value = form.data.entitlements[f.key];
                        return (
                            <div key={f.key} className="flex items-center justify-between gap-3 text-sm">
                                <span>{f.label}{f.from_sprint ? <span className="ml-1 text-xs text-lumora-muted">(from Sprint {f.from_sprint})</span> : null}</span>
                                {f.type === 'bool' ? (
                                    <Toggle label={f.label} checked={!!value} onChange={(v) => setFeature(f.key, v)} />
                                ) : (
                                    <span className="flex items-center gap-2">
                                        <input aria-label={f.label} type="number" min={0} disabled={value === null} value={value === null ? '' : String(value ?? 0)} onChange={(e) => setFeature(f.key, e.target.value === '' ? 0 : Number(e.target.value))}
                                            className="w-20 rounded-lg bg-white px-2 py-1 text-right ring-1 ring-lumora-line disabled:opacity-40" />
                                        <label className="flex items-center gap-1 text-xs font-bold">
                                            <input type="checkbox" className="accent-lumora-charcoal" checked={value === null} onChange={(e) => setFeature(f.key, e.target.checked ? null : 0)} /> Unlimited
                                        </label>
                                    </span>
                                )}
                            </div>
                        );
                    })}
                </div>

                {!plan.is_free && (
                    <details className="text-sm">
                        <summary className="cursor-pointer font-bold">App store product IDs</summary>
                        <div className="mt-3 space-y-3">
                            <Field label="Apple product ID" htmlFor={`${plan.key}-apple`}><TextInput id={`${plan.key}-apple`} value={form.data.apple_product_id} onChange={(e) => form.setData('apple_product_id', e.target.value)} /></Field>
                            <Field label="Google Play product ID" htmlFor={`${plan.key}-google`}><TextInput id={`${plan.key}-google`} value={form.data.google_product_id} onChange={(e) => form.setData('google_product_id', e.target.value)} /></Field>
                        </div>
                    </details>
                )}

                <div className="flex items-center justify-between rounded-2xl bg-white p-3 ring-1 ring-lumora-line">
                    <span className="text-sm font-bold">On sale</span>
                    <Toggle label="On sale" checked={form.data.active} disabled={plan.key === 'standard'} onChange={(v) => form.setData('active', v)} />
                </div>
                {form.errors.active && <Alert tone="error">{form.errors.active}</Alert>}
                <Button type="submit" variant="dark" block loading={form.processing}>Save {plan.name}</Button>
            </form>
        </Card>
    );
}
