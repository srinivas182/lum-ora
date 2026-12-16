import { Shield } from './ui';

/** Left panel for every HQ sign-in screen. */
export const hqAside = (
    <div className="space-y-5">
        <span className="inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-lumora-yellow text-lumora-charcoal"><Shield /></span>
        <h2 className="font-display text-5xl leading-[1.02] font-extrabold tracking-tight">Lumora HQ</h2>
        <p className="max-w-md text-lg text-white/70">Content, families, safety and integrations. Staff only, with two-factor sign-in on every account.</p>
    </div>
);
