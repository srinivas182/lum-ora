import { Head, Link, router, usePage } from '@inertiajs/react';
import { DEFAULT_CHOICE } from '@lumora/avatar';
import { worldCssVariables, worlds, type WorldKey } from '@lumora/tokens';
import { useState, type ReactNode } from 'react';
import type { Learner } from '../lib/api';
import { useLowData } from '../lib/low-data';
import { AvatarBadge } from './avatar';
import BreakHost from './BreakHost';
import CelebrationHost from './Celebration';
import ForgotPin from './ForgotPin';
import { Alert, Button, OtpInput } from './ui';
import { tr } from '../lib/i18n';

export interface LearnPageProps {
    learner: Learner;
    ownLogin: boolean;
    pinSet: boolean;
}

/** Sprint 11B: the learner's text size choice on this browser (Me → Text size). */
export const TEXT_SIZES = [1, 1.15, 1.3] as const;
export function textScale(): number {
    try {
        const v = Number(localStorage.getItem('lumora.textScale'));
        return (TEXT_SIZES as readonly number[]).includes(v) ? v : 1;
    } catch {
        return 1;
    }
}

const NAV = () => [
    { href: '/learn/home', key: 'home', label: tr('door.home'), icon: '🏠' },
    { href: '/learn/explore', key: 'explore', label: tr('door.explore'), icon: '🧭' },
    { href: '/learn/learn', key: 'learn', label: tr('door.learn'), icon: '📘' },
    { href: '/learn/build', key: 'build', label: tr('door.build'), icon: '🧩' },
    { href: '/learn/me', key: 'me', label: tr('door.me'), icon: '🙂' },
] as const;

/**
 * The learner's world on the website, same design as the app:
 * - Sunny Clay: big picture buttons, no menus.
 * - Sunrise Trail: a bottom bar (side bar on large screens).
 * - The Studio: a floating dock.
 * The lock (grown-ups) asks for the parent PIN before leaving the child's world.
 */
export default function LearnLayout({ title, children, active, bare = false }: { title: string; children: ReactNode; active: ReturnType<typeof NAV>[number]['key'] | 'avatar' | 'portfolio' | 'onboarding'; bare?: boolean }) {
    const { learner, ownLogin, pinSet } = usePage().props as unknown as LearnPageProps;
    const world: WorldKey = learner.world.key;
    const w = worlds[world];
    const lowData = useLowData();
    const [gate, setGate] = useState(false);

    return (
        <div data-world={world} style={{ ...(worldCssVariables(world) as React.CSSProperties), background: w.colors.background, color: w.colors.text, fontSize: `${w.typeScale * textScale()}rem` }} className="min-h-screen">
            <Head title={`${title} · Lumora`} />
            <a href="#lm-main" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-white focus:px-4 focus:py-2 focus:font-bold">{tr('a11y.skip')}</a>
            <header className="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 pt-5">
                <Link href="/learn/me" className="flex items-center gap-3" aria-label="Me">
                    <AvatarBadge choice={learner.avatar ?? DEFAULT_CHOICE} world={world} size={world === 'little' ? 64 : 52} />
                    <span className="font-display text-xl font-extrabold">{learner.display_name}</span>
                </Link>
                <div className="flex items-center gap-2">
                    {lowData.enabled && <span className="rounded-full border px-3 py-1 text-xs font-bold" style={{ borderColor: w.colors.border }}>{tr('lowData.chip')}</span>}
                    {ownLogin ? (
                        <form method="post" action="/sign-out" onSubmit={(e) => { e.preventDefault(); router.post('/sign-out'); }}>
                            <button type="submit" className="rounded-2xl border px-4 py-2 text-sm font-bold" style={{ borderColor: w.colors.border, background: w.colors.surface }}>{tr('me.signOut')}</button>
                        </form>
                    ) : (
                        <button type="button" aria-label={tr('who.grownUps')} onClick={() => setGate(true)} className="flex items-center justify-center rounded-2xl border" style={{ width: w.touchTarget, height: w.touchTarget, borderColor: w.colors.border, background: w.colors.surface }}>
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden><path d="M6 11h12v9H6z" /><path d="M8.5 11V8a3.5 3.5 0 0 1 7 0v3" /></svg>
                        </button>
                    )}
                </div>
            </header>

            <main id="lm-main" tabIndex={-1} className={`mx-auto max-w-5xl space-y-5 px-4 py-6 ${world === 'rising' ? 'pb-28 lg:pb-6' : 'pb-28'}`}>{children}</main>

            {bare ? null : world === 'little' ? (
                active !== 'home' && (
                    <div className="fixed inset-x-0 bottom-4 flex justify-center">
                        <Link href="/learn/home" className="rounded-[34px] px-8 py-4 font-display text-2xl font-extrabold shadow-lg" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>🏠 Home</Link>
                    </div>
                )
            ) : (
                <nav aria-label="Main" className={world === 'future'
                    ? 'fixed inset-x-0 bottom-4 mx-auto flex w-fit gap-1 rounded-full border p-1.5 shadow-xl'
                    : 'fixed inset-x-0 bottom-0 flex justify-around border-t p-2'} style={{ background: w.colors.surface, borderColor: w.colors.border }}>
                    {NAV().map((n) => (
                        <Link key={n.key} href={n.href} aria-current={active === n.key ? 'page' : undefined}
                            className={`flex min-h-12 flex-col items-center justify-center rounded-full px-4 text-xs font-bold ${world === 'future' ? 'flex-row gap-2 text-sm' : ''}`}
                            style={active === n.key ? { background: w.colors.accentSoft, color: w.colors.text } : { color: w.colors.textMuted }}>
                            <span aria-hidden className="text-lg">{n.icon}</span>{n.label}
                        </Link>
                    ))}
                </nav>
            )}

            {active !== 'onboarding' && <CelebrationHost learnerUuid={learner.uuid} world={world} />}
            {active !== 'onboarding' && <BreakHost learnerUuid={learner.uuid} world={world} every={learner.break_every ?? 0} language={learner.home_language} />}
            {gate && <ParentGate pinSet={pinSet} onClose={() => setGate(false)} />}
        </div>
    );
}

/** Leave the child's world: the parent PIN when set (same rule as the app). */
function ParentGate({ pinSet, onClose }: { pinSet: boolean; onClose: () => void }) {
    const [pin, setPin] = useState('');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const [forgot, setForgot] = useState(false);
    const leave = (to: 'parent' | 'who', value = pin) => {
        setBusy(true);
        router.post('/learn/leave', { pin: value, to }, {
            onError: (e) => { setError(e.pin ?? tr('ui.that-pin-is-not-right')); setPin(''); setBusy(false); },
        });
    };

    return (
        <div role="dialog" aria-modal="true" aria-label={tr('gate.title')} className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div className="w-full max-w-sm space-y-4 rounded-3xl bg-white p-6 text-lumora-charcoal">
                <h2 className="font-display text-2xl font-extrabold">{tr('gate.title')}</h2>
                {forgot ? (
                    <ForgotPin onCancel={() => setForgot(false)} onDone={(token, newPin) => new Promise<void>((resolve, reject) => {
                        router.post('/learn/leave', { verification_token: token, new_pin: newPin, new_pin_confirmation: newPin, to: 'parent' }, { onSuccess: () => resolve(), onError: (e) => reject(new Error(Object.values(e)[0] ?? tr('ui.could-not-save-the-pin'))) });
                    })} />
                ) : pinSet ? (
                    <>
                        <p className="text-sm text-lumora-muted">{tr('ui.enter-the-parent-pin-to-leave')}</p>
                        <OtpInput length={4} masked value={pin} onChange={setPin} label={tr('ui.parent-pin')} invalid={!!error} onComplete={(v) => leave('who', v)} />
                        {error && <Alert tone="error">{error}</Alert>}
                        <button type="button" onClick={() => setForgot(true)} className="block text-sm font-bold underline">{tr('ui.forgot-the-pin')}</button>
                    </>
                ) : (
                    <p className="text-sm text-lumora-muted">{tr('ui.set-a-parent-pin-in-account')}</p>
                )}
                {!forgot && <div className="flex gap-2">
                    <Button variant="ghost" onClick={onClose}>{tr('common.back')}</Button>
                    {!pinSet && <Button variant="dark" loading={busy} onClick={() => leave('who')}>{tr('me.switch')}</Button>}
                    {!pinSet && <Button variant="dark" loading={busy} onClick={() => leave('parent')}>{tr('who.grownUps')}</Button>}
                </div>}
            </div>
        </div>
    );
}
