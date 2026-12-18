import { Head } from '@inertiajs/react';
import { worldKeys, worlds } from '@lumora/tokens';
import { useEffect, useState, type ReactNode } from 'react';
import { Logo, Lumi } from './ui';

const panels = {
    little: { headline: 'Small sparks.', sub: 'Big pictures, spoken prompts and gentle breaks for ages 1–7.' },
    rising: { headline: 'Learning that follows their grade.', sub: 'CAPS lessons, topic mastery and real badges for ages 8–13.' },
    future: { headline: 'Big possibilities.', sub: 'Subjects, careers and real skills for ages 14–18.' },
} as const;

/**
 * Branded split screen for every sign-in, sign-up and recovery screen
 * (UI standard). The left panel previews the three age worlds; on phones it
 * collapses into a header so the form comes first.
 */
export default function AuthLayout({ title, children, aside, dark = false }: { title: string; children: ReactNode; aside?: ReactNode; dark?: boolean }) {
    const [index, setIndex] = useState(1);
    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const timer = window.setInterval(() => setIndex((i) => (i + 1) % worldKeys.length), 5000);
        return () => window.clearInterval(timer);
    }, []);
    const key = worldKeys[index];
    const world = worlds[key];

    return (
        <>
            <Head title={title} />
            <div className="min-h-screen bg-lumora-canvas lg:grid lg:grid-cols-[minmax(420px,5fr)_7fr]">
                <aside className="relative overflow-hidden bg-lumora-charcoal px-6 py-6 text-white lg:flex lg:min-h-screen lg:flex-col lg:justify-between lg:px-12 lg:py-10">
                    <div className="pointer-events-none absolute -top-40 -right-40 h-[520px] w-[520px] rounded-full bg-lumora-yellow/20 blur-3xl" />
                    <div className="relative flex items-center justify-between">
                        <a href="/" aria-label="Lumora home">
                            <Logo dark />
                        </a>
                        {dark && <span className="rounded-full bg-white/10 px-3 py-1 font-display text-xs font-bold text-lumora-yellow">HQ</span>}
                    </div>

                    <div className="relative hidden lg:block">
                        {aside ?? (
                            <>
                                <div className="mb-8 flex items-end gap-6">
                                    <Lumi size={128} />
                                    <div className="mb-4 rounded-3xl rounded-bl-md bg-white px-5 py-4 text-lumora-charcoal shadow-xl">
                                        <p className="font-display text-sm font-extrabold">Sawubona! I’m Lumi.</p>
                                        <p className="text-sm text-lumora-muted">I’ll guide your children in every world.</p>
                                    </div>
                                </div>
                                <h2 className="font-display text-5xl leading-[1.02] font-extrabold tracking-tight" aria-live="polite">
                                    {panels[key].headline}
                                </h2>
                                <p className="mt-4 max-w-md text-lg text-white/70">{panels[key].sub}</p>
                                <div className="mt-8 flex flex-wrap gap-2">
                                    {worldKeys.map((k, i) => (
                                        <button
                                            key={k}
                                            type="button"
                                            onClick={() => setIndex(i)}
                                            className={`rounded-full px-4 py-2 font-display text-sm font-bold transition ${i === index ? 'bg-lumora-yellow text-lumora-charcoal' : 'bg-white/10 text-white/80 hover:bg-white/15'}`}
                                        >
                                            {worlds[k].band} <span className="opacity-60">{worlds[k].ages.from}–{worlds[k].ages.to}</span>
                                        </button>
                                    ))}
                                </div>
                                <div className="mt-6 h-2 w-40 overflow-hidden rounded-full bg-white/10">
                                    <div className="h-full rounded-full transition-all duration-700" style={{ width: `${((index + 1) / 3) * 100}%`, background: world.colors.accent }} />
                                </div>
                            </>
                        )}
                    </div>

                    <p className="relative hidden text-sm text-white/50 lg:block">Built in South Africa for CAPS learners · Your data stays in South Africa</p>
                </aside>

                <main className="flex items-start justify-center px-5 py-8 sm:px-8 lg:items-center lg:py-12">
                    <div className="w-full max-w-[480px]">{children}</div>
                </main>
            </div>
        </>
    );
}
