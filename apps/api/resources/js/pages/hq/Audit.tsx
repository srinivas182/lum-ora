import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Select, TextInput } from '../../components/ui';

interface Entry { id: number; when: string; area: string; event: string | null; description: string; by: string; properties: Record<string, unknown> }
interface Page { data: Entry[]; links: { url: string | null; label: string; active: boolean }[]; total: number }

/** Audit log: who did what and when. Support staff see only their own actions. */
export default function Audit({ entries, filters, areas }: { entries: Page; filters: Record<string, string | undefined>; areas: string[] }) {
    const [f, setF] = useState({ area: filters.area ?? '', event: filters.event ?? '', user: filters.user ?? '', from: filters.from ?? '', to: filters.to ?? '' });
    const [open, setOpen] = useState<number | null>(null);
    const apply = () => router.get('/hq/audit', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true });

    return (
        <HqLayout title="Audit log">
            <Card className="!p-4">
                <form className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6" onSubmit={(e) => { e.preventDefault(); apply(); }}>
                    <Select aria-label="Area" value={f.area} onChange={(e) => setF({ ...f, area: e.target.value })}>
                        <option value="">All areas</option>
                        {areas.map((a) => <option key={a} value={a}>{a}</option>)}
                    </Select>
                    <TextInput aria-label="Event" placeholder="Event, e.g. login" value={f.event} onChange={(e) => setF({ ...f, event: e.target.value })} />
                    <TextInput aria-label="Person" placeholder="Person" value={f.user} onChange={(e) => setF({ ...f, user: e.target.value })} />
                    <TextInput aria-label="From" type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} />
                    <TextInput aria-label="To" type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} />
                    <Button type="submit" variant="dark">Filter</Button>
                </form>
            </Card>

            <Card className="mt-4 overflow-x-auto !p-0">
                <table className="w-full text-left text-sm">
                    <thead className="bg-lumora-canvas text-lumora-muted"><tr><th className="px-5 py-3">When</th><th>Who</th><th>Area</th><th>What</th></tr></thead>
                    <tbody>
                        {entries.data.map((e) => (
                            <tr key={e.id} className="cursor-pointer border-t border-lumora-line align-top hover:bg-lumora-canvas/60" onClick={() => setOpen(open === e.id ? null : e.id)}>
                                <td className="px-5 py-3 whitespace-nowrap text-lumora-muted">{new Date(e.when).toLocaleString('en-ZA')}</td>
                                <td className="py-3 font-bold">{e.by}</td>
                                <td className="py-3"><span className="rounded-full bg-lumora-canvas px-2 py-0.5 text-xs font-bold">{e.area}</span></td>
                                <td className="py-3 pr-5">
                                    {e.description}
                                    {open === e.id && Object.keys(e.properties).length > 0 && (
                                        <pre className="mt-2 overflow-x-auto rounded-xl bg-lumora-charcoal p-3 text-xs text-white">{JSON.stringify(e.properties, null, 2)}</pre>
                                    )}
                                </td>
                            </tr>
                        ))}
                        {entries.data.length === 0 && <tr><td colSpan={4} className="px-5 py-8 text-center text-lumora-muted">Nothing matches these filters.</td></tr>}
                    </tbody>
                </table>
            </Card>
            <nav className="mt-4 flex flex-wrap gap-1" aria-label="Pages">
                {entries.links.map((l, i) => (
                    l.url ? (
                        <Link key={i} href={l.url} preserveState className={`rounded-lg px-3 py-1.5 text-sm font-bold ${l.active ? 'bg-lumora-charcoal text-white' : 'bg-white ring-1 ring-lumora-line'}`} dangerouslySetInnerHTML={{ __html: l.label }} />
                    ) : (
                        <span key={i} className="rounded-lg px-3 py-1.5 text-sm text-lumora-muted" dangerouslySetInnerHTML={{ __html: l.label }} />
                    )
                ))}
            </nav>
        </HqLayout>
    );
}
