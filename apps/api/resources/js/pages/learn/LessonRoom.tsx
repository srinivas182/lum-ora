import LessonRoom from '../../components/LessonRoom';
import { tr } from '../../lib/i18n';
import type { LearnPageProps } from '../../components/LearnLayout';

/** Sprint 17C: the learner's side of the live lesson room. */
export default function LearnLessonRoom({ lessonUuid, learner }: LearnPageProps & { lessonUuid: string }) {
    return (
        <main className="min-h-screen bg-lumora-canvas p-4 sm:p-6">
            <LessonRoom joinPath={`/api/v1/learners/${learner.uuid}/lessons/${lessonUuid}/join`} backHref="/learn/teachers" title={tr('room.title')} />
        </main>
    );
}
