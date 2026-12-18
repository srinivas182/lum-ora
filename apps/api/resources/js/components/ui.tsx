import { sanitiseCode } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useId, useRef, useState, type ButtonHTMLAttributes, type InputHTMLAttributes, type ReactNode } from 'react';

/* ------------------------------------------------------------------ */
/* Brand                                                               */
/* ------------------------------------------------------------------ */

export function Logo({ dark = false, size = 36 }: { dark?: boolean; size?: number }) {
    return (
        <span className="inline-flex items-center gap-2.5">
            <img src="/lumora-logo.png" alt="" width={size} height={size} className="rounded-[10px]" />
            <span className={`font-display text-xl font-extrabold tracking-tight ${dark ? 'text-white' : 'text-lumora-charcoal'}`}>Lumora</span>
        </span>
    );
}

/** Lumi, the yellow guide, as a lightweight inline SVG. */
export function Lumi({ size = 120, mood = 'happy' }: { size?: number; mood?: 'happy' | 'thinking' | 'celebrating' }) {
    return (
        <svg width={size} height={size} viewBox="0 0 120 120" role="img" aria-label="Lumi">
            <ellipse cx="60" cy="112" rx="28" ry="5" fill="rgba(23,32,45,0.12)" />
            {[-18, 0, 18].map((dx) => (
                <line key={dx} x1={60 + dx / 2} y1="22" x2={60 + dx} y2="8" stroke="#E2A91E" strokeWidth="5" strokeLinecap="round" />
            ))}
            <circle cx="60" cy="60" r="42" fill="url(#lumi-g)" />
            <defs>
                <radialGradient id="lumi-g" cx="0.35" cy="0.3" r="0.8">
                    <stop offset="0" stopColor="#FFE08A" />
                    <stop offset="1" stopColor="#F5C84B" />
                </radialGradient>
            </defs>
            <circle cx="46" cy="56" r="8" fill="#fff" />
            <circle cx="74" cy="56" r="8" fill="#fff" />
            <circle cx={mood === 'thinking' ? 48 : 47} cy={mood === 'thinking' ? 53 : 57} r="4.5" fill="#17202D" />
            <circle cx={mood === 'thinking' ? 76 : 75} cy={mood === 'thinking' ? 53 : 57} r="4.5" fill="#17202D" />
            <circle cx="38" cy="70" r="5" fill="#F7A27A" opacity="0.7" />
            <circle cx="82" cy="70" r="5" fill="#F7A27A" opacity="0.7" />
            {mood === 'celebrating' ? (
                <path d="M47 72 Q60 88 73 72 Z" fill="#17202D" />
            ) : (
                <path d="M48 74 Q60 84 72 74" stroke="#17202D" strokeWidth="4" fill="none" strokeLinecap="round" />
            )}
        </svg>
    );
}

/** World name in the world's own accent colours. */
export function WorldChip({ world, label }: { world: WorldKey; label?: string }) {
    const w = worlds[world];
    return (
        <span
            className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-display text-xs font-bold"
            style={{ background: w.colors.surface, color: w.colors.accentText, boxShadow: `inset 0 0 0 1.5px ${w.colors.border}` }}
        >
            <i className="h-2 w-2 rounded-full" style={{ background: w.colors.accent }} />
            {label ?? `${w.band} · ${w.name}`}
        </span>
    );
}

/* ------------------------------------------------------------------ */
/* Controls                                                            */
/* ------------------------------------------------------------------ */

type ButtonVariant = 'primary' | 'dark' | 'ghost' | 'danger' | 'link';

const buttonStyles: Record<ButtonVariant, string> = {
    primary: 'bg-lumora-yellow text-lumora-charcoal hover:brightness-95 shadow-[0_6px_0_#d9a92c] active:translate-y-[2px] active:shadow-[0_4px_0_#d9a92c]',
    dark: 'bg-lumora-charcoal text-white hover:bg-lumora-slate',
    ghost: 'bg-white text-lumora-charcoal ring-1 ring-inset ring-lumora-line hover:bg-lumora-canvas',
    danger: 'bg-white text-[#B42318] ring-1 ring-inset ring-[#F3C1BC] hover:bg-[#FEF3F2]',
    link: 'bg-transparent text-lumora-charcoal underline underline-offset-4 decoration-lumora-yellow decoration-2 hover:decoration-lumora-charcoal',
};

export function Button({ variant = 'primary', loading = false, block = false, className = '', children, disabled, ...rest }: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: ButtonVariant; loading?: boolean; block?: boolean }) {
    return (
        <button
            type="button"
            {...rest}
            disabled={disabled || loading}
            className={`inline-flex items-center justify-center gap-2 font-display text-[15px] font-extrabold transition focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-lumora-yellow disabled:cursor-not-allowed disabled:opacity-60 ${variant === 'link' ? '' : 'min-h-12 rounded-2xl px-5'} ${buttonStyles[variant]} ${block ? 'w-full' : ''} ${className}`}
        >
            {loading && <span className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden />}
            {children}
        </button>
    );
}

export function Field({ label, error, hint, children, htmlFor }: { label: string; error?: string; hint?: ReactNode; children: ReactNode; htmlFor?: string }) {
    return (
        <div className="space-y-1.5">
            <label htmlFor={htmlFor} className="block text-sm font-bold text-lumora-charcoal">
                {label}
            </label>
            {children}
            {error ? (
                <p role="alert" className="text-sm font-medium text-[#B42318]">
                    {error}
                </p>
            ) : hint ? (
                <p className="text-sm text-lumora-muted">{hint}</p>
            ) : null}
        </div>
    );
}

const inputBase =
    'block w-full min-h-12 rounded-2xl border-0 bg-white px-4 text-[16px] text-lumora-charcoal ring-1 ring-inset ring-lumora-line placeholder:text-[#98A2B3] focus:outline-none focus:ring-2 focus:ring-lumora-charcoal transition';

export function TextInput({ invalid, className = '', ...rest }: InputHTMLAttributes<HTMLInputElement> & { invalid?: boolean }) {
    return <input {...rest} aria-invalid={invalid || undefined} className={`${inputBase} ${invalid ? 'ring-[#F04438]' : ''} ${className}`} />;
}

export function Select({ invalid, className = '', children, ...rest }: React.SelectHTMLAttributes<HTMLSelectElement> & { invalid?: boolean }) {
    return (
        <select {...rest} aria-invalid={invalid || undefined} className={`${inputBase} appearance-none bg-[url('data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2212%22 height=%228%22><path d=%22M1 1l5 5 5-5%22 stroke=%22%2317202D%22 stroke-width=%222%22 fill=%22none%22/></svg>')] bg-[length:12px] bg-[right_16px_center] bg-no-repeat pr-10 ${className}`}>
            {children}
        </select>
    );
}

/** Password with a show/hide eye (UI standard: on every password field). */
export function PasswordInput({ invalid, ...rest }: InputHTMLAttributes<HTMLInputElement> & { invalid?: boolean }) {
    const [visible, setVisible] = useState(false);
    return (
        <div className="relative">
            <TextInput {...rest} invalid={invalid} type={visible ? 'text' : 'password'} className="pr-12" />
            <button
                type="button"
                onClick={() => setVisible((v) => !v)}
                className="absolute inset-y-0 right-1 my-1 flex w-10 items-center justify-center rounded-xl text-lumora-muted hover:bg-lumora-canvas hover:text-lumora-charcoal"
                aria-label={visible ? 'Hide password' : 'Show password'}
                aria-pressed={visible}
            >
                {visible ? <EyeOff /> : <Eye />}
            </button>
        </div>
    );
}

/**
 * Segmented code boxes (UI standard). One real input drives the boxes, so
 * paste, SMS/email autofill ("one-time-code") and screen readers all work.
 * Typing auto-advances; the last digit submits.
 */
export function OtpInput({ length = 6, value, onChange, onComplete, invalid, autoFocus = true, masked = false, label = 'Code' }: { length?: number; value: string; onChange: (v: string) => void; onComplete?: (v: string) => void; invalid?: boolean; autoFocus?: boolean; masked?: boolean; label?: string }) {
    const ref = useRef<HTMLInputElement>(null);
    const [focused, setFocused] = useState(false);
    const id = useId();

    useEffect(() => {
        if (autoFocus) ref.current?.focus();
    }, [autoFocus]);

    return (
        <div className="relative" onClick={() => ref.current?.focus()}>
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <input
                id={id}
                ref={ref}
                value={value}
                inputMode="numeric"
                autoComplete="one-time-code"
                pattern="\d*"
                maxLength={length}
                onFocus={() => setFocused(true)}
                onBlur={() => setFocused(false)}
                onChange={(e) => {
                    const next = sanitiseCode(e.target.value, length);
                    onChange(next);
                    if (next.length === length) onComplete?.(next);
                }}
                className="absolute inset-0 h-full w-full cursor-text opacity-0"
                aria-invalid={invalid || undefined}
            />
            <div className="flex justify-between gap-2" aria-hidden>
                {Array.from({ length }, (_, i) => {
                    const char = value[i] ?? '';
                    const active = focused && (i === value.length || (i === length - 1 && value.length === length));
                    return (
                        <div
                            key={i}
                            className={`flex aspect-[4/5] w-full max-w-14 items-center justify-center rounded-2xl bg-white font-display text-2xl font-extrabold text-lumora-charcoal ring-inset transition ${
                                invalid ? 'ring-2 ring-[#F04438]' : active ? 'ring-2 ring-lumora-charcoal shadow-[0_0_0_4px_rgba(245,200,75,0.45)]' : char ? 'ring-2 ring-lumora-charcoal/40' : 'ring-1 ring-lumora-line'
                            }`}
                        >
                            {char ? (masked ? '•' : char) : active ? <span className="h-7 w-0.5 animate-pulse bg-lumora-charcoal" /> : ''}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

export function Toggle({ checked, onChange, disabled, label }: { checked: boolean; onChange: (v: boolean) => void; disabled?: boolean; label: string }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={`relative inline-flex h-8 w-14 shrink-0 items-center rounded-full transition disabled:opacity-60 ${checked ? 'bg-lumora-charcoal' : 'bg-[#D0D5DD]'}`}
        >
            <span className={`inline-block h-6 w-6 rounded-full bg-white shadow transition ${checked ? 'translate-x-7' : 'translate-x-1'}`}>
                {checked && <span className="mt-[9px] ml-[7px] block h-1.5 w-2.5 -rotate-45 border-b-2 border-l-2 border-lumora-charcoal" />}
            </span>
        </button>
    );
}

export function Alert({ tone = 'info', children }: { tone?: 'info' | 'error' | 'success' | 'warning'; children: ReactNode }) {
    const styles = {
        info: 'bg-white ring-lumora-line text-lumora-charcoal',
        error: 'bg-[#FEF3F2] ring-[#FECDCA] text-[#912018]',
        success: 'bg-[#ECFDF3] ring-[#ABEFC6] text-[#085D3A]',
        warning: 'bg-[#FFF8E6] ring-[#F5C84B] text-[#7A4D00]',
    }[tone];
    return (
        <div role={tone === 'error' ? 'alert' : 'status'} className={`rounded-2xl px-4 py-3 text-sm font-medium ring-1 ring-inset ${styles}`}>
            {children}
        </div>
    );
}

export function Card({ children, className = '' }: { children: ReactNode; className?: string }) {
    return <div className={`rounded-3xl bg-white p-6 shadow-[0_14px_34px_rgba(23,32,45,0.06)] ring-1 ring-lumora-line/70 ${className}`}>{children}</div>;
}

/** Progress for stepped flows. */
export function Steps({ current, total, label }: { current: number; total: number; label?: string }) {
    return (
        <div className="space-y-2">
            <div className="flex gap-1.5" role="progressbar" aria-valuemin={1} aria-valuemax={total} aria-valuenow={current} aria-label={label ?? `Step ${current} of ${total}`}>
                {Array.from({ length: total }, (_, i) => (
                    <span key={i} className={`h-1.5 flex-1 rounded-full transition ${i < current ? 'bg-lumora-charcoal' : 'bg-lumora-line'}`} />
                ))}
            </div>
            {label && <p className="text-xs font-bold tracking-wide text-lumora-muted uppercase">{label}</p>}
        </div>
    );
}

/** A seconds countdown that ticks once per second. */
export function useCountdown(seconds: number, key: unknown): number {
    const [left, setLeft] = useState(seconds);
    useEffect(() => {
        setLeft(seconds);
        if (seconds <= 0) return;
        const started = Date.now();
        const timer = window.setInterval(() => {
            const remaining = Math.max(0, seconds - Math.floor((Date.now() - started) / 1000));
            setLeft(remaining);
            if (remaining === 0) window.clearInterval(timer);
        }, 1000);
        return () => window.clearInterval(timer);
    }, [seconds, key]);
    return left;
}

/* ------------------------------------------------------------------ */
/* Icons (inline, no icon font or CDN)                                 */
/* ------------------------------------------------------------------ */

const icon = (path: ReactNode, size = 20) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
        {path}
    </svg>
);
export const Eye = () => icon(<><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></>);
export const EyeOff = () => icon(<><path d="M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.2M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6" /><path d="m2 2 20 20" /><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" /></>);
export const ArrowLeft = () => icon(<path d="M19 12H5m6-6-6 6 6 6" />);
export const Check = ({ size = 20 }: { size?: number }) => icon(<path d="M20 6 9 17l-5-5" />, size);
export const Shield = () => icon(<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3Z" />);
export const Phone = () => icon(<><rect x="6" y="2" width="12" height="20" rx="3" /><path d="M11 18h2" /></>);
export const Mail = () => icon(<><rect x="3" y="5" width="18" height="14" rx="3" /><path d="m3 7 9 6 9-6" /></>);
export const Plus = () => icon(<path d="M12 5v14M5 12h14" />);
export const Users = () => icon(<><circle cx="9" cy="8" r="3.5" /><path d="M2.5 20a6.5 6.5 0 0 1 13 0" /><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6" /></>);
export const School = () => icon(<><path d="m3 9 9-5 9 5-9 5-9-5Z" /><path d="M7 11v5c0 1.5 2.2 3 5 3s5-1.5 5-3v-5" /></>);
export const Spark = () => icon(<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6" />);
export const Teacher = () => icon(<><rect x="3" y="4" width="18" height="12" rx="2" /><path d="M8 20h8M12 16v4" /></>);
