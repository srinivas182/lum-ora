import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { Button, Card, Field, TextInput } from '../../components/ui';

interface PaymentRow {
    id: number; receipt_number: string; paid_at: string | null; payer: string | null; learner: string; plan: string;
    gateway: string; amount_cents: number; refunded_cents: number; status: string;
}

const rand = (cents: number) => `R${(cents / 100).toFixed(2)}`;

/** HQ → Payments: search, receipts and refunds. Refunds are admin-only and audited. */
export default function Payments({ payments, q }: { payments: PaymentRow[]; q: string }) {
    const [search, setSearch] = useState(q);
    const can = (usePage().props as { auth?: { can?: { refunds?: boolean } } }).auth?.can;

    return (
        <HqLayout title="Payments">
            <form className="mb-5 flex max-w-xl gap-3" onSubmit={(e) => { e.preventDefault(); router.get('/hq/payments', { q: search }, { preserveState: true }); }}>
                <TextInput aria-label="Search payments" placeholder="Receipt number, email or phone" value={search} onChange={(e) => setSearch(e.target.value)} />
                <Button type="submit" variant="dark">Search</Button>
            </form>
            <Card className="overflow-x-auto p-0">
                <table className="w-full text-left text-sm">
                    <thead className="border-b border-black/5 text-lumora-muted">
                        <tr>{['Receipt', 'Paid', 'Parent', 'Learner', 'Plan', 'Gateway', 'Amount', 'Status', ''].map((h) => <th key={h} className="px-4 py-3 font-semibold">{h}</th>)}</tr>
                    </thead>
                    <tbody>
                        {payments.length === 0 && <tr><td colSpan={9} className="px-4 py-8 text-center text-lumora-muted">No payments yet.</td></tr>}
                        {payments.map((p) => <Row key={p.id} p={p} canRefund={!!can?.refunds} />)}
                    </tbody>
                </table>
            </Card>
        </HqLayout>
    );
}

function Row({ p, canRefund }: { p: PaymentRow; canRefund: boolean }) {
    const [open, setOpen] = useState(false);
    const left = p.amount_cents - p.refunded_cents;
    const form = useForm({ amount_rand: (left / 100).toFixed(2), reason: '' });

    return (
        <>
            <tr className="border-b border-black/5">
                <td className="px-4 py-3 font-mono">{p.receipt_number}</td>
                <td className="px-4 py-3">{p.paid_at}</td>
                <td className="px-4 py-3">{p.payer ?? '—'}</td>
                <td className="px-4 py-3">{p.learner}</td>
                <td className="px-4 py-3">{p.plan}</td>
                <td className="px-4 py-3">{p.gateway === 'payfast' ? 'PayFast' : 'Paystack'}</td>
                <td className="px-4 py-3">{rand(p.amount_cents)}{p.refunded_cents > 0 && <span className="block text-xs text-lumora-muted">−{rand(p.refunded_cents)} refunded</span>}</td>
                <td className="px-4 py-3"><StatusPill tone={p.status === 'paid' ? 'green' : 'grey'}>{p.status.replace('_', ' ')}</StatusPill></td>
                <td className="whitespace-nowrap px-4 py-3 text-right">
                    <a className="font-semibold underline" href={`/hq/payments/${p.id}/receipt`}>Receipt</a>
                    {canRefund && left > 0 && <button type="button" className="ml-4 font-semibold text-red-700 underline" onClick={() => setOpen(!open)}>Refund</button>}
                </td>
            </tr>
            {open && (
                <tr className="bg-lumora-canvas">
                    <td colSpan={9} className="px-4 py-4">
                        <form className="flex flex-wrap items-end gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/payments/${p.id}/refund`, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                            <Field label={`Amount (up to ${rand(left)})`} htmlFor={`amt-${p.id}`} error={form.errors.amount_rand}>
                                <TextInput id={`amt-${p.id}`} type="number" step="0.01" min="0.01" max={(left / 100).toFixed(2)} value={form.data.amount_rand} onChange={(e) => form.setData('amount_rand', e.target.value)} className="max-w-36" />
                            </Field>
                            <Field label="Reason (kept in the audit log)" htmlFor={`why-${p.id}`} error={form.errors.reason}>
                                <TextInput id={`why-${p.id}`} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="min-w-72" />
                            </Field>
                            <Button type="submit" variant="dark" loading={form.processing}>Send refund</Button>
                        </form>
                    </td>
                </tr>
            )}
        </>
    );
}
