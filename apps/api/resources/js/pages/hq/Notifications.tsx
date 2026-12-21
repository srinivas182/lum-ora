import { router, useForm } from '@inertiajs/react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, TextInput } from '../../components/ui';

type Template = { name: string; code: string; status: string } | null;
interface Type {
    key: string; audience: 'parent' | 'learner' | 'teacher' | 'any'; label: string; description: string;
    channels: string[]; defaults: string[]; urgent: boolean; can_opt_out: boolean; active: boolean;
    templates: Record<string, Template>;
}
interface Props {
    types: Type[];
    delivery: { channel: string; status: string; n: number }[];
    push: { expo: boolean; web: boolean; devices: Record<string, number> };
    whatsapp: boolean;
}

const CHANNEL: Record<string, string> = { in_app: 'In Lumora', push: 'Push', whatsapp: 'WhatsApp', email: 'E-mail', sms: 'SMS' };
const statusTone = (s?: string) => (s === 'APPROVED' ? 'bg-emerald-100 text-emerald-800' : s === 'REJECTED' || s === 'NOT FOUND' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800');

/** HQ → Notifications (Sprint 6C). */
export default function Notifications({ types, delivery, push, whatsapp }: Props) {
    const channels = [...new Set(delivery.map((d) => d.channel))];
    return (
        <HqLayout title="Notifications" actions={<Button variant="ghost" onClick={() => router.post('/hq/notifications/test', {}, { preserveScroll: true })}>Send me a test</Button>}>
            <div className="max-w-5xl space-y-6">
                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <p className="text-sm text-lumora-muted">App push (Expo)</p>
                        <p className="text-lg font-semibold">{push.expo ? 'Connected' : 'Not connected'}</p>
                        <p className="text-sm text-lumora-muted">{(push.devices.ios ?? 0) + (push.devices.android ?? 0)} phones · set up in Integrations</p>
                    </Card>
                    <Card>
                        <p className="text-sm text-lumora-muted">Website push</p>
                        <p className="text-lg font-semibold">{push.web ? 'Connected' : 'No keys yet'}</p>
                        <p className="text-sm text-lumora-muted">{push.devices.web ?? 0} browsers</p>
                        <Button variant="ghost" className="mt-2" onClick={() => { if (!push.web || window.confirm('New keys sign every browser out of notifications. Continue?')) router.post('/hq/notifications/vapid', {}, { preserveScroll: true }); }}>
                            {push.web ? 'Replace keys' : 'Generate keys'}
                        </Button>
                    </Card>
                    <Card>
                        <p className="text-sm text-lumora-muted">WhatsApp</p>
                        <p className="text-lg font-semibold">{whatsapp ? 'Connected' : 'Not connected'}</p>
                        <p className="text-sm text-lumora-muted">Messages without an approved template go by SMS, then e-mail.</p>
                        {whatsapp && <Button variant="ghost" className="mt-2" onClick={() => router.post('/hq/notifications/templates/refresh', {}, { preserveScroll: true })}>Refresh template status</Button>}
                    </Card>
                </div>

                <Card className="space-y-2">
                    <h2 className="text-lg font-semibold">Last 7 days</h2>
                    {channels.length === 0 ? <p className="text-sm text-lumora-muted">Nothing sent yet.</p> : (
                        <table className="w-full text-sm">
                            <thead><tr className="text-left text-lumora-muted"><th className="py-1">Channel</th>{['sent', 'held', 'queued', 'skipped', 'failed'].map((s) => <th key={s}>{s}</th>)}</tr></thead>
                            <tbody>{channels.map((c) => <tr key={c} className="border-t border-lumora-line"><td className="py-1.5">{CHANNEL[c] ?? c}</td>{['sent', 'held', 'queued', 'skipped', 'failed'].map((s) => <td key={s}>{delivery.find((d) => d.channel === c && d.status === s)?.n ?? 0}</td>)}</tr>)}</tbody>
                        </table>
                    )}
                    <p className="text-xs text-lumora-muted">Held messages wait for the family’s quiet hours to end (default 20:00–07:00). Learners get at most two outside messages a day; safety alerts are never held or capped.</p>
                </Card>

                {(['parent', 'learner', 'teacher', 'any'] as const).filter((a) => types.some((t) => t.audience === a)).map((audience) => (
                    <section key={audience} className="space-y-3">
                        <h2 className="text-lg font-semibold">{{ parent: 'Parents', learner: 'Learners', teacher: 'Teachers', any: 'Everyone' }[audience]}</h2>
                        {types.filter((t) => t.audience === audience).map((t) => <TypeCard key={t.key} type={t} />)}
                    </section>
                ))}
            </div>
        </HqLayout>
    );
}

function TypeCard({ type }: { type: Type }) {
    const form = useForm({
        defaults: type.defaults,
        active: type.active,
        templates: { en: { name: type.templates.en?.name ?? '', code: type.templates.en?.code ?? 'en' }, zu: { name: type.templates.zu?.name ?? '', code: type.templates.zu?.code ?? 'zu' } },
    });
    const toggle = (c: string) => form.setData('defaults', form.data.defaults.includes(c) ? form.data.defaults.filter((x) => x !== c) : [...form.data.defaults, c]);
    return (
        <Card className="space-y-3">
            <form onSubmit={(e) => { e.preventDefault(); form.put(`/hq/notifications/types/${type.key}`, { preserveScroll: true }); }} className="space-y-3">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p className="font-semibold">{type.label} {type.urgent && <span className="ml-1 rounded bg-red-100 px-1.5 text-xs text-red-800">urgent</span>}</p>
                        <p className="text-sm text-lumora-muted">{type.description}</p>
                    </div>
                    {!type.urgent && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} /> On</label>}
                </div>
                <fieldset className="flex flex-wrap gap-3 text-sm" disabled={!type.can_opt_out}>
                    <legend className="mb-1 text-xs text-lumora-muted">On by default {type.can_opt_out ? '(each family can change this)' : '(always on: families can’t turn this off)'}</legend>
                    {type.channels.map((c) => <label key={c} className="flex items-center gap-1.5"><input type="checkbox" checked={form.data.defaults.includes(c)} onChange={() => toggle(c)} />{CHANNEL[c] ?? c}</label>)}
                </fieldset>
                {type.channels.includes('whatsapp') && (
                    <div className="grid gap-2 sm:grid-cols-2">
                        {(['en', 'zu'] as const).map((l) => (
                            <label key={l} className="text-sm">
                                <span className="mb-1 flex items-center gap-2 text-xs text-lumora-muted">WhatsApp template · {l === 'en' ? 'English' : 'isiZulu'}
                                    {type.templates[l]?.status && <span className={`rounded px-1.5 ${statusTone(type.templates[l]?.status)}`}>{type.templates[l]?.status}</span>}
                                </span>
                                <TextInput value={form.data.templates[l].name} placeholder={`lumora_${type.key}`} onChange={(e) => form.setData('templates', { ...form.data.templates, [l]: { ...form.data.templates[l], name: e.target.value } })} />
                            </label>
                        ))}
                    </div>
                )}
                <Button type="submit" variant="ghost" loading={form.processing}>Save</Button>
            </form>
        </Card>
    );
}
