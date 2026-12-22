import { router } from '@inertiajs/react';
import { lessonTime } from '@lumora/core';
import React, { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, TextInput } from '../../components/ui';

interface Dispute { uuid: string; starts_at: string; minutes: number; subject: string; teacher: { name: string }; learner: { first_name: string }; price_cents: number; recording_url: string | null; dispute_reason: string | null; disputed_at: string | null; note: string | null }
interface Payout { id: number; teacher: string; month: string; lessons: number; gross_cents: number; commission_cents: number; net_cents: number; status: string; bank_reference: string | null; paid_at: string | null; bank: string | null }
interface Review { id: number; rating: number; comment: string; flagged: boolean; by: string; teacher: string; at: string }
interface Props { reviews: Review[]; disputes: Dispute[]; payouts: Payout[]; months: string[]; month: string | null; totals: { held_cents: number; to_pay_cents: number; this_month: string } }

/** Rand amounts as "R1 216.00": space thousands, point decimals (locale-independent). */
const R = (c: number) => { const [whole, part] = (Math.abs(c) / 100).toFixed(2).split('.'); return `${c < 0 ? '−' : ''}R${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}.${part}`; };

/**
 * HQ → Lessons & payouts (Sprint 17B): settle questioned lessons, build and
 * pay monthly teacher payouts (CSV for the bank, then mark paid with the
 * bank reference), and credit EFT payments to a family's lesson wallet.
 */
export default function Lessons({ reviews, disputes, payouts, months, month, totals }: Props) {
    const lastMonth = (() => { const [y, m] = totals.this_month.split('-').map(Number); const d = new Date(Date.UTC(y, m - 2, 1)); return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`; })();
    const [build, setBuild] = useState(lastMonth);
    const [refs, setRefs] = useState<Record<number, string>>({});
    const [credit, setCredit] = useState({ contact: '', amount: '', reference: '' });
    const exportMonth = month ?? months[0] ?? lastMonth;
    return (
        <HqLayout title="Lessons & payouts">
            <div className="max-w-6xl space-y-6">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Card><p className="text-sm text-lumora-muted">Held for booked and unreleased lessons</p><p className="font-display text-3xl font-extrabold">{R(totals.held_cents)}</p></Card>
                    <Card><p className="text-sm text-lumora-muted">Payouts waiting to be paid</p><p className="font-display text-3xl font-extrabold">{R(totals.to_pay_cents)}</p></Card>
                </div>

                <Card>
                    <h2 className="font-display text-xl font-extrabold">Questioned lessons ({disputes.length})</h2>
                    <p className="text-sm text-lumora-muted">The family raised a question within 48 hours. Watch the recording if there is one, then refund the wallet or release to the teacher. The note is sent to the family.</p>
                    {disputes.length === 0 && <p className="mt-3 text-sm">Nothing to settle.</p>}
                    <ul className="mt-3 space-y-3">{disputes.map((d) => <DisputeRow key={d.uuid} d={d} />)}</ul>
                </Card>

                <Card>
                    <h2 className="font-display text-xl font-extrabold">Review comments waiting ({reviews.length})</h2>
                    <p className="text-sm text-lumora-muted">Only sessions both people joined can be rated. Stars count straight away; a comment shows on the teacher’s profile only once you approve it. Contact details are removed automatically.</p>
                    {reviews.length === 0 && <p className="mt-3 text-sm">Nothing waiting.</p>}
                    <ul className="mt-3 space-y-2">
                        {reviews.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-50 p-3">
                                <span><span className="font-bold">{r.teacher}</span> · <span style={{ color: '#F5B301' }}>{'★'.repeat(r.rating)}</span> · by a {r.by}{r.flagged && <span className="ml-2 rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-800">Flagged by moderation</span>}<br /><span className="text-sm">“{r.comment}”</span></span>
                                <span className="flex gap-2">
                                    <Button onClick={() => router.put(`/hq/reviews/${r.id}`, { approve: true }, { preserveScroll: true })}>Approve</Button>
                                    <Button variant="ghost" onClick={() => router.put(`/hq/reviews/${r.id}`, { approve: false }, { preserveScroll: true })}>Hide comment</Button>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>

                <Card>
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="font-display text-xl font-extrabold">Teacher payouts</h2>
                            <p className="text-sm text-lumora-muted">Built automatically on the 1st from last month’s released lessons. Export the CSV for the bank, pay by EFT, then mark each paid.</p>
                        </div>
                        <div className="flex flex-wrap items-end gap-2">
                            <Field label="Month" htmlFor="bm"><TextInput id="bm" value={build} onChange={(e) => setBuild(e.target.value)} placeholder="2027-02" /></Field>
                            <Button variant="ghost" onClick={() => router.post('/hq/payouts/build', { month: build }, { preserveScroll: true })}>Build now</Button>
                            <a href={`/hq/payouts/${exportMonth}.csv`} className="rounded-full px-4 py-2 text-sm font-bold ring-1 ring-lumora-line">Bank CSV · {exportMonth}</a>
                        </div>
                    </div>
                    <div className="mt-3 flex flex-wrap gap-2">
                        <button type="button" onClick={() => router.get('/hq/lessons')} className={`rounded-full px-3 py-1 text-sm font-bold ${!month ? 'bg-lumora-charcoal text-white' : 'bg-slate-100'}`}>All</button>
                        {months.map((m) => <button key={m} type="button" onClick={() => router.get('/hq/lessons', { month: m })} className={`rounded-full px-3 py-1 text-sm font-bold ${month === m ? 'bg-lumora-charcoal text-white' : 'bg-slate-100'}`}>{m}</button>)}
                    </div>
                    <table className="mt-4 w-full text-left text-sm">
                        <thead><tr className="text-lumora-muted"><th className="py-2">Teacher</th><th>Month</th><th>Lessons</th><th>Gross</th><th>Commission</th><th>To pay</th><th>Bank</th><th>Status</th></tr></thead>
                        <tbody>
                            {payouts.map((p) => (
                                <tr key={p.id} className="border-t border-lumora-line align-middle">
                                    <td className="py-2 font-semibold">{p.teacher}</td><td>{p.month}</td><td>{p.lessons}</td><td>{R(p.gross_cents)}</td><td>{R(p.commission_cents)}</td><td className="font-bold">{R(p.net_cents)}</td>
                                    <td>{p.bank ?? <span className="text-red-700">No bank details</span>}</td>
                                    <td>
                                        {p.status === 'paid' ? <span className="text-emerald-700">Paid {p.paid_at} · {p.bank_reference}</span> : (
                                            <span className="flex gap-2">
                                                <TextInput aria-label={`Bank reference for ${p.teacher}`} placeholder="Bank reference" value={refs[p.id] ?? ''} onChange={(e) => setRefs({ ...refs, [p.id]: e.target.value })} />
                                                <Button disabled={!refs[p.id]} onClick={() => router.put(`/hq/payouts/${p.id}/paid`, { reference: refs[p.id] }, { preserveScroll: true })}>Paid</Button>
                                            </span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {payouts.length === 0 && <tr><td colSpan={8} className="py-3 text-lumora-muted">No payouts yet.</td></tr>}
                        </tbody>
                    </table>
                </Card>

                <Card>
                    <h2 className="font-display text-xl font-extrabold">Payment received by EFT</h2>
                    <p className="text-sm text-lumora-muted">Credit a family’s lesson wallet when they paid outside the payment gateways. Logged with your name.</p>
                    <div className="mt-3 grid gap-3 sm:grid-cols-4">
                        <Field label="Parent e-mail or phone" htmlFor="cc"><TextInput id="cc" value={credit.contact} onChange={(e) => setCredit({ ...credit, contact: e.target.value })} /></Field>
                        <Field label="Amount (R)" htmlFor="ca"><TextInput id="ca" inputMode="decimal" value={credit.amount} onChange={(e) => setCredit({ ...credit, amount: e.target.value })} /></Field>
                        <Field label="Bank reference" htmlFor="cr"><TextInput id="cr" value={credit.reference} onChange={(e) => setCredit({ ...credit, reference: e.target.value })} /></Field>
                        <div className="self-end"><Button onClick={() => router.post('/hq/wallet/credit', credit, { preserveScroll: true, onSuccess: () => setCredit({ contact: '', amount: '', reference: '' }) })}>Add to wallet</Button></div>
                    </div>
                </Card>
            </div>
        </HqLayout>
    );
}

function DisputeRow({ d }: { d: Dispute }) {
    const [note, setNote] = useState('');
    const settle = (outcome: 'refund' | 'release') => router.put(`/hq/lessons/${d.uuid}/resolve`, { outcome, note }, { preserveScroll: true });
    return (
        <li className="rounded-2xl bg-slate-50 p-3">
            <p className="font-bold">{lessonTime(d.starts_at)} · {d.subject} · {d.teacher.name} with {d.learner.first_name} · {R(d.price_cents)}</p>
            <p className="text-sm">“{d.dispute_reason}”</p>
            {d.recording_url && <a href={d.recording_url} target="_blank" rel="noreferrer" className="text-sm font-bold underline">Watch the recording</a>}
            <div className="mt-2 flex flex-wrap gap-2">
                <TextInput aria-label="Note to the family" placeholder="Note to the family (required)" value={note} onChange={(e) => setNote(e.target.value)} />
                <Button onClick={() => settle('refund')}>Refund the family</Button>
                <Button variant="ghost" onClick={() => settle('release')}>Release to the teacher</Button>
            </div>
        </li>
    );
}
