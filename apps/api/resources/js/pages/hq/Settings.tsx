import { useForm } from '@inertiajs/react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, Select, TextInput } from '../../components/ui';

interface Setting { key: string; label: string; help: string; default: number; min: number; max: number; value: number }
interface TextSetting { key: string; label: string; help: string; max: number; value: string }

/** Platform limits and receipt details HQ can change without a deploy. Every change is audited. */
interface Badge { key: string; name: string; description: string; icon: string; active: boolean }
interface Voice { language: string; name: string; source: 'device' | 'azure' | 'google'; voice: string | null }

export default function Settings({ settings, business, badges, voices, speechProviders }: { settings: Setting[]; business: TextSetting[]; badges: Badge[]; voices: Voice[]; speechProviders: { azure: boolean; google: boolean } }) {
    const form = useForm({
        ...Object.fromEntries(settings.map((s) => [s.key, String(s.value)])),
        ...Object.fromEntries(business.map((s) => [s.key, s.value])),
    } as Record<string, string>);

    return (
        <HqLayout title="Settings">
            <form className="max-w-2xl space-y-6" onSubmit={(e) => { e.preventDefault(); form.put('/hq/settings', { preserveScroll: true }); }}>
                <Card className="space-y-5">
                    <h2 className="text-lg font-semibold">Limits</h2>
                    {settings.map((s) => (
                        <Field key={s.key} label={s.label} htmlFor={s.key} error={form.errors[s.key]} hint={`${s.help} Between ${s.min} and ${s.max}; default ${s.default}.`}>
                            <TextInput id={s.key} type="number" min={s.min} max={s.max} value={form.data[s.key]} onChange={(e) => form.setData(s.key, e.target.value)} className="max-w-40" />
                        </Field>
                    ))}
                </Card>
                <Card className="space-y-5">
                    <div>
                        <h2 className="text-lg font-semibold">Business details on receipts</h2>
                        <p className="text-sm text-lumora-muted">With a VAT number, receipts become tax invoices showing the 15% VAT included in the price.</p>
                    </div>
                    {business.map((s) => (
                        <Field key={s.key} label={s.label} htmlFor={s.key} error={form.errors[s.key]} hint={s.help}>
                            <TextInput id={s.key} maxLength={s.max} value={form.data[s.key]} onChange={(e) => form.setData(s.key, e.target.value)} />
                        </Field>
                    ))}
                </Card>
                <Button type="submit" variant="dark" loading={form.processing}>Save settings</Button>
            </form>
            <BadgesCard badges={badges} />
            <VoicesCard voices={voices} providers={speechProviders} />
        </HqLayout>
    );
}

/** Badge names and wording (Sprint 4D). Earned by learning, never bought; no points. */
function BadgesCard({ badges }: { badges: Badge[] }) {
    const form = useForm({ badges });
    const set = (i: number, patch: Partial<Badge>) => form.setData('badges', form.data.badges.map((b, j) => (j === i ? { ...b, ...patch } : b)));
    return (
        <form className="mt-6 max-w-2xl" onSubmit={(e) => { e.preventDefault(); form.put('/hq/settings/badges', { preserveScroll: true }); }}>
            <Card className="space-y-4">
                <div><h2 className="text-lg font-semibold">Badges</h2><p className="text-sm text-lumora-muted">Shown to learners when they earn them. Placeholder wording until Lumora signs it off.</p></div>
                {form.data.badges.map((b, i) => (
                    <div key={b.key} className="grid gap-2 rounded-xl border border-lumora-line p-3 sm:grid-cols-[64px_1fr]">
                        <Field label="Icon" htmlFor={`bi-${b.key}`}><TextInput id={`bi-${b.key}`} maxLength={8} value={b.icon} onChange={(e) => set(i, { icon: e.target.value })} /></Field>
                        <div className="space-y-2">
                            <Field label="Name" htmlFor={`bn-${b.key}`}><TextInput id={`bn-${b.key}`} maxLength={60} value={b.name} onChange={(e) => set(i, { name: e.target.value })} /></Field>
                            <Field label="How it’s earned" htmlFor={`bd-${b.key}`}><TextInput id={`bd-${b.key}`} maxLength={200} value={b.description} onChange={(e) => set(i, { description: e.target.value })} /></Field>
                            <label className="flex items-center gap-2 text-sm font-bold"><input type="checkbox" checked={b.active} onChange={(e) => set(i, { active: e.target.checked })} /> In use</label>
                        </div>
                    </div>
                ))}
                <Button type="submit" variant="dark" loading={form.processing}>Save badges</Button>
            </Card>
        </form>
    );
}

/** Read-aloud voice per language (S4-4). */
function VoicesCard({ voices, providers }: { voices: Voice[]; providers: { azure: boolean; google: boolean } }) {
    const form = useForm({ voices });
    const set = (i: number, patch: Partial<Voice>) => form.setData('voices', form.data.voices.map((v, j) => (j === i ? { ...v, ...patch } : v)));
    return (
        <form className="mt-6 max-w-2xl" onSubmit={(e) => { e.preventDefault(); form.put('/hq/settings/voices', { preserveScroll: true }); }}>
            <Card className="space-y-4">
                <div>
                    <h2 className="text-lg font-semibold">Read-aloud voices</h2>
                    <p className="text-sm text-lumora-muted">The phone or browser’s own voice is free and works offline. Azure or Google voices sound better for some languages; each piece of text is spoken once and cached. Set up the providers in Integrations first.</p>
                </div>
                <table className="w-full text-sm">
                    <thead className="text-left text-xs uppercase text-lumora-muted"><tr><th className="py-2">Language</th><th>Voice from</th><th>Voice name (optional)</th></tr></thead>
                    <tbody className="divide-y divide-lumora-line">
                        {form.data.voices.map((v, i) => (
                            <tr key={v.language}>
                                <td className="py-2 font-bold">{v.name}</td>
                                <td><Select aria-label={`${v.name} voice from`} value={v.source} onChange={(e) => set(i, { source: e.target.value as Voice['source'] })}>
                                    <option value="device">Device</option>
                                    <option value="azure" disabled={!providers.azure}>Azure{providers.azure ? '' : ' (not set up)'}</option>
                                    <option value="google" disabled={!providers.google}>Google{providers.google ? '' : ' (not set up)'}</option>
                                </Select></td>
                                <td><TextInput aria-label={`${v.name} voice name`} placeholder={v.source === 'azure' ? 'e.g. en-ZA-LeahNeural' : ''} disabled={v.source === 'device'} value={v.voice ?? ''} onChange={(e) => set(i, { voice: e.target.value })} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <Button type="submit" variant="dark" loading={form.processing}>Save voices</Button>
            </Card>
        </form>
    );
}
