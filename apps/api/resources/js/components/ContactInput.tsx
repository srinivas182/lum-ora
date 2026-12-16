import { isEmail, normalisePhone } from '@lumora/core';
import { Field, Mail, Phone, TextInput } from './ui';

export type ContactMethod = 'phone' | 'email';

/** Phone (WhatsApp/SMS) or email tabs with live validation. */
export default function ContactInput({ method, onMethod, value, onChange, error }: { method: ContactMethod; onMethod: (m: ContactMethod) => void; value: string; onChange: (v: string) => void; error?: string }) {
    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-1 rounded-2xl bg-white p-1 ring-1 ring-inset ring-lumora-line" role="tablist" aria-label="Sign in with">
                {(['phone', 'email'] as const).map((m) => (
                    <button
                        key={m}
                        type="button"
                        role="tab"
                        aria-selected={method === m}
                        onClick={() => { onMethod(m); onChange(''); }}
                        className={`flex min-h-11 items-center justify-center gap-2 rounded-xl font-display text-sm font-extrabold transition ${method === m ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted hover:text-lumora-charcoal'}`}
                    >
                        {m === 'phone' ? <Phone /> : <Mail />} {m === 'phone' ? 'Mobile number' : 'Email'}
                    </button>
                ))}
            </div>
            {method === 'phone' ? (
                <Field label="Mobile number" htmlFor="contact" error={error} hint="We’ll send a code by WhatsApp, or SMS if WhatsApp doesn’t arrive.">
                    <div className="flex gap-2">
                        <span className="flex min-h-12 shrink-0 items-center rounded-2xl bg-white px-3 font-bold whitespace-nowrap ring-1 ring-inset ring-lumora-line" aria-hidden>
                            🇿🇦 +27
                        </span>
                        <TextInput id="contact" type="tel" inputMode="tel" autoComplete="tel" placeholder="082 123 4567" value={value} onChange={(e) => onChange(e.target.value)} invalid={!!error} />
                    </div>
                </Field>
            ) : (
                <Field label="Email address" htmlFor="contact" error={error}>
                    <TextInput id="contact" type="email" autoComplete="email" placeholder="you@example.co.za" value={value} onChange={(e) => onChange(e.target.value)} invalid={!!error} />
                </Field>
            )}
        </div>
    );
}

/** The value to send to the API, or an error message. */
export function contactValue(method: ContactMethod, value: string): { value?: string; error?: string } {
    if (method === 'email') return isEmail(value) ? { value: value.trim().toLowerCase() } : { error: 'Enter a valid email address.' };
    const phone = normalisePhone(value);
    return phone ? { value: phone } : { error: 'Enter a valid mobile number, like 082 123 4567.' };
}
