import { router } from '@inertiajs/react';
import { useState } from 'react';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { Alert, Button, Card, TextInput } from '../../components/ui';

interface Result {
    found: boolean;
    parent?: { name: string; email: string | null; phone: string | null; joined: string | null; last_login: string | null; status: string };
    learners?: { first_name: string; age: number; world: string; has_own_login: boolean; closed: boolean }[];
}

/** Support lookup by the parent's phone or email. Every lookup is audited. */
export default function Families({ q, result }: { q: string; result: Result | null }) {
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
                        <thead className="text-lumora-muted"><tr><th className="py-2">Child</th><th>Age</th><th>World</th><th>Login</th><th /></tr></thead>
                        <tbody>
                            {result.learners?.map((l, i) => (
                                <tr key={i} className="border-t border-lumora-line">
                                    <td className="py-2 font-bold">{l.first_name}</td>
                                    <td>{l.age}</td>
                                    <td>{l.world}</td>
                                    <td>{l.has_own_login ? 'Own login' : 'Parent device'}</td>
                                    <td>{l.closed && <StatusPill tone="red">Closed</StatusPill>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            )}
        </HqLayout>
    );
}
