import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card } from '../../components/ui';

interface Case { uuid: string; source: string; category: string; summary: string; priority: 'urgent' | 'normal'; status: string; owner: string | null; learner: { name: string; uuid: string } | null; opened_at: string; notes: { by: string; at: string; text: string }[] }
interface Props { status: string; counts: Record<string, number>; cases: Case[] }

const SOURCE: Record<string, string> = { content_report: 'Content report', lum_flag: 'Lum AI safety flag', lum_wording: 'Lumi wording report', evidence: 'Blocked upload', sim_flag: 'Career simulation flag' };
const FILTERS = [['active', 'Open and in review'], ['open', 'Open'], ['in_review', 'In review'], ['resolved', 'Resolved'], ['dismissed', 'Dismissed'], ['all', 'All']] as const;

/** HQ → Safety (Sprint 11D): one queue for everything flagged, with owners, statuses, notes and an audit trail. */
export default function Safety({ status, counts, cases }: Props) {
    return (
        <HqLayout title="Safety">
            <div className="max-w-5xl space-y-5">
                <p className="text-lumora-muted">Everything a person or an automatic check flagged. Cases hold what happened, never a learner’s words; 14+ chats stay private. Every change is in the audit log.</p>
                <div className="flex flex-wrap gap-2">
                    {FILTERS.map(([key, label]) => (
                        <Link key={key} href={`/hq/safety?status=${key}`} className={`rounded-full px-4 py-2 text-sm font-bold ring-1 ring-lumora-line ${status === key ? 'bg-lumora-charcoal text-white' : 'bg-white'}`}>
                            {label}{key !== 'active' && key !== 'all' && counts[key] ? ` (${counts[key]})` : ''}
                        </Link>
                    ))}
                </div>
                {cases.length === 0 && <Card><p className="text-lumora-muted">Nothing here. 🎉</p></Card>}
                {cases.map((c) => <CaseCard key={c.uuid} c={c} />)}
            </div>
        </HqLayout>
    );
}

function CaseCard({ c }: { c: Case }) {
    const [note, setNote] = useState('');
    const send = (body: { take?: boolean; status?: string; note?: string }) => router.put(`/hq/safety/${c.uuid}`, body, { preserveScroll: true, onSuccess: () => setNote('') });
    return (
        <Card className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2 text-xs font-bold">
                        {c.priority === 'urgent' && <span className="rounded-full bg-red-100 px-2 py-0.5 text-red-800">Urgent</span>}
                        <span className="rounded-full bg-lumora-canvas px-2 py-0.5">{SOURCE[c.source] ?? c.source}</span>
                        <span className="rounded-full bg-lumora-canvas px-2 py-0.5">{c.category}</span>
                        <span className="rounded-full bg-lumora-canvas px-2 py-0.5">{c.status.replace('_', ' ')}</span>
                    </div>
                    <p className="font-bold">{c.summary}</p>
                    <p className="text-xs text-lumora-muted">Opened {new Date(c.opened_at).toLocaleString('en-ZA')}{c.learner ? ` · learner ${c.learner.name}` : ''}{c.owner ? ` · owner ${c.owner}` : ' · no owner'}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {!c.owner && <Button variant="ghost" onClick={() => send({ take: true })}>Take it</Button>}
                    {c.status !== 'resolved' && <Button onClick={() => send({ status: 'resolved' })}>Resolve</Button>}
                    {c.status !== 'dismissed' && c.status !== 'resolved' && <Button variant="ghost" onClick={() => send({ status: 'dismissed' })}>Dismiss</Button>}
                    {(c.status === 'resolved' || c.status === 'dismissed') && <Button variant="ghost" onClick={() => send({ status: 'open' })}>Reopen</Button>}
                </div>
            </div>
            {c.notes.length > 0 && <ul className="space-y-1 rounded-xl bg-lumora-canvas p-3 text-sm">{c.notes.map((n, i) => <li key={i}><b>{n.by}</b> <span className="text-lumora-muted">{new Date(n.at).toLocaleString('en-ZA')}</span>: {n.text}</li>)}</ul>}
            <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); if (note.trim()) send({ note }); }}>
                <input aria-label="Add a note" value={note} onChange={(e) => setNote(e.target.value)} placeholder="Add a note (what you checked, what you did)" className="min-h-11 flex-1 rounded-xl border border-lumora-line px-3" />
                <Button type="submit" variant="ghost">Add note</Button>
            </form>
        </Card>
    );
}
