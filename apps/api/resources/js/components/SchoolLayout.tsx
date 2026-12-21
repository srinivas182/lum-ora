import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Logo } from './ui';

/** School Hub frame for the dashboards (Sprint 11C). */
export default function SchoolLayout({ title, school, children }: { title: string; school: string; children: ReactNode }) {
    const { auth } = usePage<{ auth: { name: string } | null }>().props;
    return (
        <>
            <Head title={`${title} · School Hub`} />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="sticky top-0 z-10 border-b border-lumora-line bg-white/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-5">
                        <Link href="/school" className="flex items-center gap-3"><Logo size={30} /><span className="hidden font-display font-extrabold sm:inline">School Hub · {school}</span></Link>
                        <div className="flex items-center gap-3">
                            <span className="hidden text-sm font-bold md:inline">{auth?.name}</span>
                            <button type="button" onClick={() => router.post('/sign-out')} className="rounded-full px-3 py-2 text-sm font-bold text-lumora-muted ring-1 ring-lumora-line">Sign out</button>
                        </div>
                    </div>
                </header>
                <main id="lm-main" className="mx-auto max-w-6xl space-y-6 px-5 py-8">{children}</main>
            </div>
        </>
    );
}
