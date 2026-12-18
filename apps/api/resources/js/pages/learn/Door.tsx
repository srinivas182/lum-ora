import { worlds } from '@lumora/tokens';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { Lumi } from '../../components/ui';

const COPY = {
    explore: { title: 'Explore', icon: '🧭', soon: 'Discovery activities and your Strength Map are coming soon.' },
    learn: { title: 'Learn', icon: '📘', soon: 'Your grade’s topics and Lum AI coaching are coming soon.' },
    build: { title: 'Build', icon: '🧩', soon: 'The Skills Workbench is coming soon.' },
} as const;

/** A door until its feature sprint lands (same as the app). */
export default function Door({ learner, door }: LearnPageProps & { door: keyof typeof COPY }) {
    const w = worlds[learner.world.key];
    const c = COPY[door];
    return (
        <LearnLayout title={c.title} active={door}>
            <div className="flex flex-col items-center gap-3 py-6">
                <span className="flex h-24 w-24 items-center justify-center rounded-[var(--lm-radius-lg)] text-5xl" style={{ background: w.colors.accentSoft }} aria-hidden>{c.icon}</span>
                <h1 className="font-display text-3xl font-extrabold">{c.title}</h1>
            </div>
            <div className="flex items-center gap-4 rounded-3xl border bg-white p-4" style={{ borderColor: w.colors.border }}>
                <Lumi size={64} mood="thinking" />
                <p className="font-bold">{c.soon}</p>
            </div>
        </LearnLayout>
    );
}
