import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { api, type InAppNotifications } from '../lib/api';
import { Alert, Logo } from './ui';
import { tr } from '../lib/i18n';

interface Shared {
    auth: { name: string; roles?: string[] } | null;
    flash: { status?: string | null; error?: string | null };
    [key: string]: unknown;
}

/** Parent portal frame: logo, family/account navigation, sign out. */
export default function ParentLayout({ title, children }: { title: string; children: ReactNode }) {
    const { auth, flash } = usePage<Shared>().props;
    const path = typeof window !== 'undefined' ? window.location.pathname : '';
    const nav = [
        { href: '/parent', label: tr('ui.my-family'), active: path === '/parent' || path.startsWith('/parent/children') },
        { href: '/parent/account', label: tr('ui.account-security'), active: path.startsWith('/parent/account') },
    ];

    return (
        <>
            <Head title={title} />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="sticky top-0 z-10 border-b border-lumora-line bg-white/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-5">
                        <Link href="/parent" aria-label={tr('ui.my-family')}><Logo size={32} /></Link>
                        <nav className="hidden items-center gap-1 rounded-full bg-lumora-canvas p-1 sm:flex" aria-label={tr('ui.parent-portal')}>
                            {nav.map((item) => (
                                <Link key={item.href} href={item.href} className={`rounded-full px-4 py-2 font-display text-sm font-bold ${item.active ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted hover:text-lumora-charcoal'}`}>
                                    {item.label}
                                </Link>
                            ))}
                        </nav>
                        <div className="flex items-center gap-3">
                            {auth?.roles?.some((r) => r === 'school_admin' || r === 'school_educator') && <Link href="/school" className="hidden text-sm font-bold underline sm:inline">School Hub</Link>}
                            <Bell />
                            <span className="hidden text-sm font-bold md:inline">{auth?.name}</span>
                            <button type="button" onClick={() => router.post('/sign-out')} className="rounded-full px-3 py-2 text-sm font-bold text-lumora-muted ring-1 ring-lumora-line hover:text-lumora-charcoal">
                                {tr('me.signOut')}
                            </button>
                        </div>
                    </div>
                    <nav className="flex gap-1 px-5 pb-3 sm:hidden" aria-label={tr('ui.parent-portal')}>
                        {nav.map((item) => (
                            <Link key={item.href} href={item.href} className={`flex-1 rounded-full px-3 py-2 text-center font-display text-sm font-bold ${item.active ? 'bg-lumora-charcoal text-white' : 'bg-lumora-canvas text-lumora-muted'}`}>
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                </header>
                <main className="mx-auto max-w-5xl space-y-6 px-5 py-8">
                    {flash.status && <Alert tone="success">{flash.status}</Alert>}
                    {flash.error && <Alert tone="error">{flash.error}</Alert>}
                    {children}
                </main>
            </div>
        </>
    );
}

/** In-Lumora messages for the parent (Sprint 6C): approvals, teen privacy, safety alerts. */
function Bell() {
    const [data, setData] = useState<InAppNotifications | null>(null);
    const [open, setOpen] = useState(false);
    useEffect(() => {
        api<{ data: InAppNotifications }>('GET', '/api/v1/me/notifications').then((r) => setData(r.data)).catch(() => undefined);
    }, []);
    if (!data) return null;
    return (
        <div className="relative">
            <button type="button" aria-label={`Messages${data.unread ? `, ${data.unread} new` : ''}`} aria-expanded={open}
                onClick={() => { setOpen(!open); if (!open && data.unread) void api('POST', '/api/v1/me/notifications/read').then(() => setData({ ...data, unread: 0 })); }}
                className="relative flex h-10 w-10 items-center justify-center rounded-full ring-1 ring-lumora-line hover:bg-lumora-canvas">
                <span aria-hidden>🔔</span>
                {data.unread > 0 && <span className="absolute -right-1 -top-1 rounded-full bg-red-600 px-1.5 text-[11px] font-bold text-white">{data.unread}</span>}
            </button>
            {open && (
                <div className="absolute right-0 mt-2 w-80 rounded-2xl border border-lumora-line bg-white p-2 shadow-lg">
                    {data.items.length === 0 ? <p className="p-3 text-sm text-lumora-muted">{tr('ui.no-messages-yet')}</p> : (
                        <ul className="max-h-96 overflow-y-auto">
                            {data.items.map((n) => (
                                <li key={n.uuid}>
                                    <Link href={n.url ?? '#'} className="block rounded-xl p-3 hover:bg-lumora-canvas">
                                        <p className={`text-sm ${n.read ? '' : 'font-bold'}`}>{n.title}</p>
                                        <p className="text-xs text-lumora-muted">{n.body}</p>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
