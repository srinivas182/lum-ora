import { useForm } from '@inertiajs/react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Field, TextInput } from '../../components/ui';

interface Setting { key: string; label: string; help: string; default: number; min: number; max: number; value: number }

/** Platform limits HQ can change without a deploy. Every change is audited. */
export default function Settings({ settings }: { settings: Setting[] }) {
    const form = useForm(Object.fromEntries(settings.map((s) => [s.key, String(s.value)])) as Record<string, string>);

    return (
        <HqLayout title="Settings">
            <Card className="max-w-2xl">
                <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); form.put('/hq/settings', { preserveScroll: true }); }}>
                    {settings.map((s) => (
                        <Field key={s.key} label={s.label} htmlFor={s.key} error={form.errors[s.key]} hint={`${s.help} Between ${s.min} and ${s.max}; default ${s.default}.`}>
                            <TextInput id={s.key} type="number" min={s.min} max={s.max} value={form.data[s.key]} onChange={(e) => form.setData(s.key, e.target.value)} className="max-w-40" />
                        </Field>
                    ))}
                    <Button type="submit" variant="dark" loading={form.processing}>Save settings</Button>
                </form>
            </Card>
        </HqLayout>
    );
}
