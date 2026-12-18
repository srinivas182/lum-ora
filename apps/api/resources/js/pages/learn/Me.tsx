import { Link, router } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { AvatarFigure } from '../../components/avatar';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { WorldChip } from '../../components/ui';
import { useLowData } from '../../lib/low-data';

/** Me: avatar, world, low-data mode, portfolio; switch learner (behind the parent gate) or sign out. */
export default function Me({ learner, ownLogin }: LearnPageProps) {
    const w = worlds[learner.world.key];
    const lowData = useLowData();
    return (
        <LearnLayout title="Me" active="me">
            <div className="flex flex-wrap items-center gap-5 rounded-[var(--lm-radius-lg)] border bg-white p-5" style={{ borderColor: w.colors.border }}>
                <AvatarFigure choice={learner.avatar} world={learner.world.key} size={120} title={`${learner.first_name}'s avatar`} />
                <div className="space-y-2">
                    <h1 className="font-display text-3xl font-extrabold">{learner.display_name}</h1>
                    <p className="text-sm" style={{ color: w.colors.textMuted }}>Your world: {w.band}{learner.grade ? ` · ${learner.grade.name}` : ''}</p>
                    <WorldChip world={learner.world.key} />
                    <div className="flex flex-wrap gap-2 pt-2">
                        <Link href="/learn/avatar" className="rounded-2xl bg-lumora-charcoal px-4 py-2.5 font-display font-extrabold text-white">{learner.avatar_set ? 'Change my avatar' : 'Make my avatar'}</Link>
                        <Link href="/learn/portfolio" className="rounded-2xl px-4 py-2.5 font-display font-extrabold ring-1 ring-lumora-line">My portfolio</Link>
                    </div>
                </div>
            </div>

            <fieldset className="space-y-3 rounded-[var(--lm-radius-lg)] border bg-white p-5" style={{ borderColor: w.colors.border }}>
                <legend className="px-1 font-display text-lg font-extrabold">Low-data mode{lowData.enabled ? ' · on' : ''}</legend>
                <p className="text-sm" style={{ color: w.colors.textMuted }}>Turns off moving animations and loads smaller pictures.</p>
                <div className="flex gap-1 rounded-2xl bg-lumora-canvas p-1" role="radiogroup">
                    {(['auto', 'on', 'off'] as const).map((p) => (
                        <button key={p} type="button" role="radio" aria-checked={lowData.preference === p} onClick={() => lowData.setPreference(p)}
                            className={`min-h-11 flex-1 rounded-xl font-display text-sm font-extrabold ${lowData.preference === p ? 'bg-lumora-charcoal text-white' : 'text-lumora-muted'}`}>
                            {p === 'auto' ? 'Automatic' : p === 'on' ? 'Always on' : 'Off'}
                        </button>
                    ))}
                </div>
            </fieldset>

            {ownLogin && <button type="button" onClick={() => router.post('/sign-out')} className="font-bold underline">Sign out</button>}
        </LearnLayout>
    );
}
