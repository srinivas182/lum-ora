import LessonRoom from '../../components/LessonRoom';
import { tr } from '../../lib/i18n';

/** Sprint 17C: the teacher's side of the live lesson room. */
export default function TeachLessonRoom({ lessonUuid }: { lessonUuid: string }) {
    return (
        <main className="min-h-screen bg-lumora-canvas p-4 sm:p-6">
            <LessonRoom joinPath={`/api/v1/teacher/lessons/${lessonUuid}/join`} backHref="/teach" title={tr('room.title')} />
        </main>
    );
}
