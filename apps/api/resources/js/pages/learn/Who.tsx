import { Head, Link, router } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { AvatarBadge } from '../../components/avatar';
import { Logo, Lumi } from '../../components/ui';
import type { Account } from '../../lib/api';

/** "Who's learning?" on the website: each child tinted by their world. Grown-ups go to the parent portal. */
export default function Who({ account }: { account: Account }) {
    return (
        <div className="min-h-screen bg-lumora-canvas">
            <Head title="Who's learning? · Lumora" />
            <div className="mx-auto flex max-w-3xl flex-col items-center gap-6 px-4 py-10">
                <Logo />
                <Lumi size={96} />
                <h1 className="font-display text-4xl font-extrabold tracking-tight">Who's learning?</h1>
                <div className="flex flex-wrap justify-center gap-5">
                    {account.learners.map((child) => {
                        const w = worlds[child.world.key];
                        return (
                            <button key={child.uuid} type="button" onClick={() => router.post(`/learn/open/${child.uuid}`)} aria-label={`${child.display_name}, ${w.band}`}
                                className="flex w-40 flex-col items-center gap-2 rounded-[28px] bg-white p-4 ring-1 ring-lumora-line transition motion-safe:hover:-translate-y-1">
                                {child.avatar_set ? <AvatarBadge choice={child.avatar} world={child.world.key} size={96} /> : (
                                    <span className="flex h-24 w-24 items-center justify-center rounded-full font-display text-4xl font-extrabold" style={{ background: w.colors.accentSoft, color: w.colors.text, boxShadow: `inset 0 0 0 4px ${w.colors.accent}` }}>{child.first_name.charAt(0).toUpperCase()}</span>
                                )}
                                <span className="font-display text-lg font-extrabold">{child.display_name}</span>
                                <span className="text-xs font-bold" style={{ color: w.colors.accentText }}>{w.name}</span>
                            </button>
                        );
                    })}
                </div>
                {account.learners.length === 0 && <p className="text-lumora-muted">Add a child in the parent portal first.</p>}
                <Link href="/parent" className="rounded-2xl bg-white px-5 py-3 font-display font-extrabold ring-1 ring-lumora-line">🔒 Grown-ups</Link>
            </div>
        </div>
    );
}
