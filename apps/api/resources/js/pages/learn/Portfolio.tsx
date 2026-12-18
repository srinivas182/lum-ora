import { worlds } from '@lumora/tokens';
import { AvatarFigure } from '../../components/avatar';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';

/** Portfolio placeholder (Sprint 2C/2D): badges, mastered topics and projects fill it from Sprint 4 onwards. */
export default function Portfolio({ learner }: LearnPageProps) {
    const w = worlds[learner.world.key];
    return (
        <LearnLayout title="My portfolio" active="portfolio">
            <div className="flex flex-col items-center gap-4 rounded-[var(--lm-radius-lg)] border bg-white p-8 text-center" style={{ borderColor: w.colors.border }}>
                <AvatarFigure choice={{ ...learner.avatar, pose: 'cheer' }} world={learner.world.key} size={140} />
                <h1 className="font-display text-3xl font-extrabold">{learner.first_name}'s portfolio</h1>
                <p className="max-w-md" style={{ color: w.colors.textMuted }}>Your badges, mastered topics and projects will collect here as you learn.</p>
            </div>
        </LearnLayout>
    );
}
