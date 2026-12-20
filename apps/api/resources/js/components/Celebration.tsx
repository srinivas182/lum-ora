import { Link } from '@inertiajs/react';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { api, type Celebration as Badge } from '../lib/api';
import { useLocale, useT } from '../lib/i18n';
import { useLowData } from '../lib/low-data';

/** Ask the layout to celebrate badges from a reply (Workbench test replies carry `celebrate`). */
export function celebrate(badges: Badge[] | undefined): void {
    if (badges && badges.length > 0) window.dispatchEvent(new CustomEvent<Badge[]>('lumora:celebrate', { detail: badges }));
}

/**
 * Badge celebration (Sprint 10C, S10-5). A short, calm moment: the badge,
 * what it is for, and any avatar item it unlocked. Confetti lasts under two
 * seconds and is skipped for reduced motion and low data. Badges earned
 * elsewhere (a topic mastered in a test) are picked up when the next page opens.
 */
export default function CelebrationHost({ learnerUuid, world }: { learnerUuid: string; world: WorldKey }) {
    const t = useT();
    const locale = useLocale() === 'zu' ? 'zu' : 'en';
    const lowData = useLowData();
    const [queue, setQueue] = useState<Badge[]>([]);
    const shown = useRef(new Set<string>());
    const w = worlds[world];

    const add = useCallback((badges: Badge[]) => {
        const fresh = badges.filter((b) => !shown.current.has(b.key));
        fresh.forEach((b) => shown.current.add(b.key));
        if (fresh.length > 0) setQueue((q) => [...q, ...fresh]);
    }, []);

    useEffect(() => {
        void api<{ data: Badge[] }>('GET', `/api/v1/learners/${learnerUuid}/celebrations`).then((r) => add(r.data)).catch(() => undefined);
        const on = (e: Event) => add((e as CustomEvent<Badge[]>).detail);
        window.addEventListener('lumora:celebrate', on);
        return () => window.removeEventListener('lumora:celebrate', on);
    }, [learnerUuid, add]);

    const current = queue[0];
    const close = () => {
        if (queue.length === 1) void api('POST', `/api/v1/learners/${learnerUuid}/badges/seen`).catch(() => undefined);
        setQueue((q) => q.slice(1));
    };
    const still = typeof window !== 'undefined' && (lowData.enabled || window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    const pieces = useMemo(() => Array.from({ length: 24 }, (_, i) => ({ left: (i * 37) % 100, delay: (i % 6) * 0.08, hue: [w.colors.primary, w.colors.accent, '#F6C445', '#5BC0A8'][i % 4] })), [w]);

    if (!current) return null;
    return (
        <div role="dialog" aria-modal="true" aria-labelledby="lm-celebrate-title" className="fixed inset-0 z-50 flex items-center justify-center overflow-hidden bg-black/40 p-4">
            {!still && (
                <div aria-hidden className="pointer-events-none absolute inset-0">
                    <style>{'@keyframes lm-fall { from { transform: translateY(-10vh) rotate(0) } to { transform: translateY(105vh) rotate(540deg); opacity: 0 } }'}</style>
                    {pieces.map((p, i) => <span key={`${current.key}-${i}`} className="absolute top-0 h-3 w-2 rounded-sm" style={{ left: `${p.left}%`, background: p.hue, animation: `lm-fall 1.6s ease-in ${p.delay}s forwards` }} />)}
                </div>
            )}
            <div className="relative w-full max-w-sm space-y-3 rounded-[var(--lm-radius-lg,28px)] border p-6 text-center shadow-2xl" style={{ background: w.colors.surface, borderColor: w.colors.border, color: w.colors.text }}>
                <p className="text-sm font-bold uppercase tracking-wide" style={{ color: w.colors.textMuted }}>{t('celebrate.title')}</p>
                <div aria-hidden className="mx-auto grid h-24 w-24 place-items-center rounded-full text-5xl" style={{ background: w.colors.accentSoft }}>{current.icon}</div>
                <h2 id="lm-celebrate-title" className="font-display text-2xl font-extrabold">{current.title[locale]}</h2>
                <p style={{ color: w.colors.textMuted }}>{current.about[locale]}</p>
                {current.item && <p className="rounded-2xl px-3 py-2 font-bold" style={{ background: w.colors.accentSoft }}>{t('celebrate.item', { name: current.item.name })}</p>}
                <div className="flex justify-center gap-2 pt-1">
                    {current.item && <Link href="/learn/avatar" onClick={close} className="rounded-2xl border px-4 py-3 font-bold" style={{ borderColor: w.colors.border }}>{t('celebrate.wear')}</Link>}
                    <button type="button" autoFocus onClick={close} className="rounded-2xl px-5 py-3 font-display font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('celebrate.close')}</button>
                </div>
            </div>
        </div>
    );
}
