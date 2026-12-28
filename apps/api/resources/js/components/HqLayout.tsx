import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Alert, Logo } from './ui';

interface Shared {
    auth: { name: string; roles: string[]; can: Record<'integrations' | 'staff' | 'settings' | 'families' | 'audit' | 'plans' | 'grants' | 'payments' | 'refunds' | 'curriculum' | 'content' | 'content_edit' | 'ai' | 'schools' | 'safety' | 'insights' | 'teachers' | 'partners' | 'sponsors' | 'languages', boolean> } | null;
    flash: { status?: string | null; error?: string | null };
    errors: Record<string, string>;
    [key: string]: unknown;
}

const roleLabel: Record<string, string> = { hq_admin: 'HQ admin', support: 'Support', content_editor: 'Content editor', content_reviewer: 'Content reviewer' };

/**
 * HQ console frame: charcoal sidebar (The Studio tokens), navigation filtered
 * by permission, flash messages and a ⌘K / Ctrl+K command palette.
 */
export default function HqLayout({ title, children, actions }: { title: string; children: ReactNode; actions?: ReactNode }) {
    const { auth, flash, errors } = usePage<Shared>().props;
    const [palette, setPalette] = useState(false);
    const [query, setQuery] = useState('');
    const path = typeof window !== 'undefined' ? window.location.pathname : '';

    const nav = useMemo(
        () => [
            { href: '/hq', label: 'Dashboard', show: true },
            { href: '/hq/insights', label: 'Insights', show: !!auth?.can.insights },
            { href: '/hq/growth', label: 'Growth', show: !!auth?.can.insights },
            { href: '/hq/safety', label: 'Safety', show: !!auth?.can.safety },
            { href: '/hq/families', label: 'Families', show: !!auth?.can.families },
            { href: '/hq/schools', label: 'Schools', show: !!auth?.can.schools },
            { href: '/hq/staff', label: 'Staff', show: !!auth?.can.staff },
            { href: '/hq/curriculum', label: 'Curriculum', show: !!auth?.can.curriculum },
            { href: '/hq/content', label: 'Content', show: !!auth?.can.content },
            { href: '/hq/strengths', label: 'Strengths', show: !!auth?.can.content },
            { href: '/hq/discovery', label: 'Discovery', show: !!auth?.can.content },
            { href: '/hq/careers', label: 'Careers', show: !!auth?.can.content },
            { href: '/hq/lessons', label: 'Lessons & payouts', show: !!auth?.can.payments },
            { href: '/hq/teachers', label: 'Teachers & mentors', show: !!auth?.can.teachers },
            { href: '/hq/partners', label: 'Partners', show: !!auth?.can.partners },
            { href: '/hq/exams', label: 'Exams', show: !!auth?.can.content },
            { href: '/hq/competitions', label: 'Competitions', show: !!auth?.can.content },
            { href: '/hq/talks', label: 'Career Talks', show: !!auth?.can.content },
            { href: '/hq/sponsors', label: 'Sponsors', show: !!auth?.can.sponsors },
            { href: '/hq/languages', label: 'Languages', show: !!auth?.can.languages },
            { href: '/hq/bursaries', label: 'Bursaries', show: !!auth?.can.content },
            { href: '/hq/simulations', label: 'Simulations', show: !!auth?.can.content },
            { href: '/hq/universities', label: 'Universities', show: !!auth?.can.content },
            { href: '/hq/skills', label: 'Skills', show: !!auth?.can.content },
            { href: '/hq/badges', label: 'Badges', show: !!auth?.can.content },
            { href: '/hq/ai', label: 'AI', show: !!auth?.can.ai },
            { href: '/hq/notifications', label: 'Notifications', show: !!auth?.can.settings },
            { href: '/hq/plans', label: 'Plans', show: !!auth?.can.plans },
            { href: '/hq/payments', label: 'Payments', show: !!auth?.can.payments },
            { href: '/hq/integrations', label: 'Integrations', show: !!auth?.can.integrations },
            { href: '/hq/audit', label: 'Audit log', show: !!auth?.can.audit },
            { href: '/hq/settings', label: 'Settings', show: !!auth?.can.settings },
        ].filter((n) => n.show),
        [auth],
    );

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setPalette((p) => !p);
            }
            if (e.key === 'Escape') setPalette(false);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const matches = nav.filter((n) => n.label.toLowerCase().includes(query.toLowerCase()));
    const firstError = Object.values(errors ?? {})[0];

    return (
        <>
            <Head title={`${title} · HQ`} />
            <div className="min-h-screen bg-lumora-canvas lg:grid lg:grid-cols-[260px_1fr]">
                <aside className="flex flex-col bg-lumora-charcoal px-4 py-5 text-white lg:sticky lg:top-0 lg:h-screen">
                    <div className="flex items-center justify-between px-2">
                        <Link href="/hq"><Logo dark size={30} /></Link>
                        <span className="rounded-full bg-white/10 px-2.5 py-0.5 font-display text-xs font-bold text-lumora-yellow">HQ</span>
                    </div>
                    <button type="button" onClick={() => setPalette(true)} className="mt-6 flex items-center justify-between rounded-xl bg-white/5 px-3 py-2 text-left text-sm text-white/60 ring-1 ring-white/10 hover:bg-white/10">
                        Go to… <kbd className="rounded bg-white/10 px-1.5 text-xs">⌘K</kbd>
                    </button>
                    <nav className="mt-4 flex gap-1 overflow-x-auto lg:flex-col" aria-label="HQ">
                        {nav.map((n) => {
                            const active = n.href === '/hq' ? path === '/hq' : path.startsWith(n.href);
                            return (
                                <Link key={n.href} href={n.href} className={`shrink-0 rounded-xl px-3 py-2.5 font-display text-sm font-bold ${active ? 'bg-lumora-yellow text-lumora-charcoal' : 'text-white/75 hover:bg-white/10 hover:text-white'}`}>
                                    {n.label}
                                </Link>
                            );
                        })}
                    </nav>
                    <div className="mt-auto hidden rounded-2xl bg-white/5 p-3 lg:block">
                        <p className="text-sm font-bold">{auth?.name}</p>
                        <p className="text-xs text-white/60">{auth?.roles.map((r) => roleLabel[r] ?? r).join(', ')}</p>
                        <button type="button" onClick={() => router.post('/hq/sign-out')} className="mt-3 w-full rounded-lg bg-white/10 px-3 py-1.5 text-sm font-bold hover:bg-white/15">Sign out</button>
                    </div>
                </aside>

                <main className="min-w-0 px-5 py-7 sm:px-8">
                    <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                        <h1 className="font-display text-3xl font-extrabold tracking-tight">{title}</h1>
                        {actions}
                    </div>
                    <div className="space-y-3">
                        {flash.status && <Alert tone="success">{flash.status}</Alert>}
                        {flash.error && <Alert tone="error">{flash.error}</Alert>}
                        {firstError && <Alert tone="error">{firstError}</Alert>}
                    </div>
                    <div className="mt-4">{children}</div>
                </main>
            </div>

            {palette && (
                <div className="fixed inset-0 z-30 flex items-start justify-center bg-lumora-charcoal/50 p-4 pt-[15vh]" onClick={() => setPalette(false)}>
                    <div role="dialog" aria-label="Go to" className="w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-2xl" onClick={(e) => e.stopPropagation()}>
                        <input
                            autoFocus
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Enter' && matches[0]) router.visit(matches[0].href); }}
                            placeholder="Type a page name…"
                            className="w-full border-b border-lumora-line px-5 py-4 text-lg outline-none"
                        />
                        <ul className="max-h-72 overflow-auto p-2">
                            {matches.map((m) => (
                                <li key={m.href}>
                                    <Link href={m.href} className="block rounded-xl px-4 py-3 font-bold hover:bg-lumora-canvas">{m.label}</Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            )}
        </>
    );
}

export function StatusPill({ tone, children }: { tone: 'green' | 'yellow' | 'grey' | 'red' | 'dark'; children: ReactNode }) {
    const styles = { green: 'bg-[#ECFDF3] text-[#067647]', yellow: 'bg-[#FFF8E6] text-[#7A4D00]', grey: 'bg-lumora-canvas text-lumora-muted', red: 'bg-[#FEF3F2] text-[#B42318]', dark: 'bg-lumora-charcoal text-lumora-yellow' }[tone];
    return <span className={`inline-flex items-center rounded-full px-2.5 py-1 font-display text-xs font-bold ${styles}`}>{children}</span>;
}
