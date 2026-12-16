import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Alert, Logo } from './ui';

interface Shared {
    auth: { name: string } | null;
    flash: { status?: string | null; error?: string | null };
    [key: string]: unknown;
}

/** Parent portal frame: logo, family/account navigation, sign out. */
export default function ParentLayout({ title, children }: { title: string; children: ReactNode }) {
    const { auth, flash } = usePage<Shared>().props;
    const path = typeof window !== 'undefined' ? window.location.pathname : '';
    const nav = [
        { href: '/parent', label: 'My family', active: path === '/parent' || path.startsWith('/parent/children') },
        { href: '/parent/account', label: 'Account & security', active: path.startsWith('/parent/account') },
    ];

    return (
        <>
            <Head title={title} />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="sticky top-0 z-10 border-b border-lumora-line bg-white/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-5">
                        <Link href="/parent" aria-label="My family"><Logo size={32} /></Link>
                        <nav className="hidden items-center gap-1 rounded-full bg-lumora-canvas p-1 sm:flex" aria-label="Parent portal">
                            {nav.map((item) => (
                                <Link key={item.href} href={item.href} className={`rounded-full px-4 py-2 font-display text-sm font-bold ${item.active ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted hover:text-lumora-charcoal'}`}>
                                    {item.label}
                                </Link>
                            ))}
                        </nav>
                        <div className="flex items-center gap-3">
                            <span className="hidden text-sm font-bold md:inline">{auth?.name}</span>
                            <button type="button" onClick={() => router.post('/sign-out')} className="rounded-full px-3 py-2 text-sm font-bold text-lumora-muted ring-1 ring-lumora-line hover:text-lumora-charcoal">
                                Sign out
                            </button>
                        </div>
                    </div>
                    <nav className="flex gap-1 px-5 pb-3 sm:hidden" aria-label="Parent portal">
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
