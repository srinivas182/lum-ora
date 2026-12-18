import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import HqLayout, { StatusPill } from '../../components/HqLayout';
import { Alert, Button, Card, Field, PasswordInput, Select, TextInput, Toggle } from '../../components/ui';
import { api, messageOf } from '../../lib/api';

interface ProviderField { key: string; label: string; secret: boolean; required: boolean; help: string | null; value: string | null; is_set: boolean }
interface Provider {
    key: string; name: string; south_african: boolean; docs_url: string; setup_steps: string[]; live_test_sprint: number | null; can_send_test: boolean;
    fields: ProviderField[]; status: 'not_set_up' | 'configured' | 'enabled' | 'primary'; mode: 'test' | 'live';
    last_test: { ok: boolean; message: string; at: string } | null; health: { total: number; rate: number } | null;
}
interface Category { key: string; label: string; providers: Provider[] }

const statusPill: Record<Provider['status'], { tone: 'grey' | 'yellow' | 'green' | 'dark'; label: string }> = {
    not_set_up: { tone: 'grey', label: 'Not set up' },
    configured: { tone: 'yellow', label: 'Configured' },
    enabled: { tone: 'green', label: 'Enabled' },
    primary: { tone: 'dark', label: 'Primary' },
};

/** HQ → Integrations: every provider is set up and tested here, never in server .env files. */
export default function Integrations({ categories }: { categories: Category[] }) {
    const [tab, setTab] = useState(() => (typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('tab')) || categories[1]?.key || categories[0].key);
    const [open, setOpen] = useState<Provider | null>(null);
    const active = categories.find((c) => c.key === tab) ?? categories[0];

    useEffect(() => {
        if (open) setOpen(categories.flatMap((c) => c.providers).find((p) => p.key === open.key) ?? null);
    }, [categories]);

    return (
        <HqLayout title="Integrations">
            <div className="flex gap-1 overflow-x-auto rounded-2xl bg-white p-1 ring-1 ring-lumora-line" role="tablist">
                {categories.map((c) => (
                    <button key={c.key} role="tab" aria-selected={tab === c.key} type="button" onClick={() => setTab(c.key)}
                        className={`shrink-0 rounded-xl px-4 py-2 font-display text-sm font-extrabold ${tab === c.key ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted hover:text-lumora-charcoal'}`}>
                        {c.label}
                        {c.providers.some((p) => p.status === 'primary') && <span className="ml-1.5 inline-block h-2 w-2 rounded-full bg-[#12B76A]" aria-label="has a primary provider" />}
                    </button>
                ))}
            </div>

            <div className="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {active.providers.map((p) => (
                    <Card key={p.key} className="flex flex-col gap-3">
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <p className="font-display text-lg font-extrabold">{p.name}</p>
                                {p.south_african && <p className="text-xs font-bold text-lumora-muted">South African provider</p>}
                            </div>
                            <StatusPill tone={statusPill[p.status].tone}>{statusPill[p.status].label}</StatusPill>
                        </div>
                        {p.last_test ? (
                            <p className={`text-sm ${p.last_test.ok ? 'text-[#067647]' : 'text-[#B42318]'}`}>{p.last_test.ok ? '✓' : '✕'} {p.last_test.message}</p>
                        ) : (
                            <p className="text-sm text-lumora-muted">Not tested yet.</p>
                        )}
                        {p.health && <p className="text-sm text-lumora-muted">Delivery {p.health.rate}% · {p.health.total} messages in 24 h</p>}
                        {p.live_test_sprint !== null && p.live_test_sprint > 1 && <p className="text-xs text-lumora-muted">Live connection test arrives in Sprint {p.live_test_sprint}; until then Test checks the settings are complete.</p>}
                        <Button variant="ghost" className="mt-auto" onClick={() => setOpen(p)}>Configure</Button>
                    </Card>
                ))}
            </div>

            {open && <ProviderDrawer provider={open} onClose={() => setOpen(null)} />}
        </HqLayout>
    );
}

function ProviderDrawer({ provider, onClose }: { provider: Provider; onClose: () => void }) {
    const [values, setValues] = useState<Record<string, string>>(() => Object.fromEntries(provider.fields.map((f) => [f.key, f.secret ? '' : (f.value ?? '')])));
    const [enabled, setEnabled] = useState(provider.status === 'enabled' || provider.status === 'primary');
    const [mode, setMode] = useState(provider.mode);
    const [to, setTo] = useState('');
    const [testState, setTestState] = useState<{ status: string; to: string; error: string | null } | null>(null);
    const [error, setError] = useState<string>();
    const opts = { preserveScroll: true, preserveState: true };

    async function sendTest() {
        setError(undefined);
        try {
            let result = await api<{ id: number; status: string; final: boolean; to: string; error: string | null }>('POST', `/hq/integrations/${provider.key}/send-test`, { to });
            setTestState(result);
            for (let i = 0; i < 10 && !result.final; i++) {
                await new Promise((r) => setTimeout(r, 2000));
                result = await api('GET', `/hq/integrations/messages/${result.id}`);
                setTestState(result);
            }
        } catch (e) {
            setError(messageOf(e, 'to'));
        }
    }

    return (
        <div className="fixed inset-0 z-20 flex justify-end bg-lumora-charcoal/40" onClick={onClose}>
            <aside role="dialog" aria-label={`${provider.name} settings`} className="h-full w-full max-w-lg overflow-y-auto bg-lumora-canvas p-6 shadow-2xl" onClick={(e) => e.stopPropagation()}>
                <div className="flex items-start justify-between">
                    <div>
                        <h2 className="font-display text-2xl font-extrabold">{provider.name}</h2>
                        <a href={provider.docs_url} target="_blank" rel="noreferrer" className="text-sm font-bold underline decoration-lumora-yellow decoration-2 underline-offset-4">Provider documentation</a>
                    </div>
                    <button type="button" onClick={onClose} className="rounded-full px-3 py-1 text-sm font-bold ring-1 ring-lumora-line">Close</button>
                </div>

                <Card className="mt-5 !p-4">
                    <p className="font-bold">Setup steps</p>
                    <ol className="mt-2 list-decimal space-y-1 pl-5 text-sm text-lumora-muted">{provider.setup_steps.map((s) => <li key={s}>{s}</li>)}</ol>
                </Card>

                <form className="mt-5 space-y-4" onSubmit={(e) => { e.preventDefault(); router.put(`/hq/integrations/${provider.key}`, { values, enabled, mode }, opts); }}>
                    {provider.fields.map((f) => (
                        <Field key={f.key} label={`${f.label}${f.required ? '' : ' (optional)'}`} htmlFor={`f-${f.key}`} hint={f.secret && f.is_set ? 'Saved. Leave blank to keep it.' : (f.help ?? undefined)}>
                            {f.secret ? (
                                <PasswordInput id={`f-${f.key}`} autoComplete="off" placeholder={f.is_set ? '••••••••' : ''} value={values[f.key]} onChange={(e) => setValues({ ...values, [f.key]: e.target.value })} />
                            ) : (
                                <TextInput id={`f-${f.key}`} autoComplete="off" value={values[f.key]} onChange={(e) => setValues({ ...values, [f.key]: e.target.value })} />
                            )}
                        </Field>
                    ))}
                    <div className="flex items-center justify-between rounded-2xl bg-white p-4 ring-1 ring-lumora-line">
                        <span className="font-bold">Enabled</span>
                        <Toggle label="Enabled" checked={enabled} onChange={setEnabled} />
                    </div>
                    <Field label="Mode" htmlFor="mode">
                        <Select id="mode" value={mode} onChange={(e) => setMode(e.target.value as 'test' | 'live')}>
                            <option value="test">Test (sandbox keys)</option>
                            <option value="live">Live</option>
                        </Select>
                    </Field>
                    <Button type="submit" variant="dark" block>Save</Button>
                </form>

                <div className="mt-5 grid grid-cols-2 gap-3">
                    <Button variant="ghost" onClick={() => router.post(`/hq/integrations/${provider.key}/test`, {}, opts)}>Test connection</Button>
                    <Button variant="ghost" disabled={provider.status === 'primary'} onClick={() => router.post(`/hq/integrations/${provider.key}/primary`, {}, opts)}>
                        {provider.status === 'primary' ? 'Primary' : 'Make primary'}
                    </Button>
                </div>

                {provider.can_send_test && (
                    <Card className="mt-5 space-y-3 !p-4">
                        <p className="font-bold">Send a test message</p>
                        <div className="flex gap-2">
                            <TextInput aria-label="Send test to" placeholder={provider.key.match(/brevo|ses|mailgun|smtp/) ? 'you@lumora.co.za' : '082 123 4567'} value={to} onChange={(e) => setTo(e.target.value)} />
                            <Button variant="dark" onClick={sendTest}>Send</Button>
                        </div>
                        {error && <Alert tone="error">{error}</Alert>}
                        {testState && (
                            <Alert tone={testState.status === 'failed' ? 'error' : testState.status === 'delivered' || testState.status === 'read' ? 'success' : 'info'}>
                                {testState.to}: {testState.status}{testState.error ? ` — ${testState.error}` : ''}
                            </Alert>
                        )}
                    </Card>
                )}
            </aside>
        </div>
    );
}
