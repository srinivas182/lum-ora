import { useForm } from '@inertiajs/react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, TextInput } from '../../components/ui';

interface Setting { key: string; label: string; help: string; default: number; min: number; max: number; value: number }
interface TextSetting { key: string; label: string; help: string; max: number; value: string }

/** Platform limits and receipt details HQ can change without a deploy. Every change is audited. */
export default function Settings({ settings, business }: { settings: Setting[]; business: TextSetting[] }) {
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
        </HqLayout>
    );
}
