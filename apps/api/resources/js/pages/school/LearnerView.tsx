import { Link } from '@inertiajs/react';
import SchoolLayout from '../../components/SchoolLayout';
import { Card } from '../../components/ui';

interface View {
    learner: { uuid: string; first_name: string; grade: string | null };
    week: { days: number; goal: number; minutes: number; sessions: number; mastered: number };
    mastery_changes: { title: string; from: string; to: string }[];
    by_subject: { subject: string; practising: number; confident: number; mastered: number }[];
    weak: { title?: string; topic?: string; skill?: string; subject?: string }[];
}

/** One learner for their educator (Sprint 11C): learning progress only. */
export default function LearnerView({ school, class: cls, view }: { school: { name: string }; class: { uuid: string; name: string }; view: View }) {
    const w = view.week;
    return (
        <SchoolLayout title={view.learner.first_name} school={school.name}>
            <Link href={`/school/classes/${cls.uuid}/view`} className="text-sm font-bold underline">← {cls.name}</Link>
            <h1 className="font-display text-4xl font-extrabold tracking-tight">{view.learner.first_name}</h1>
            <p className="text-lumora-muted">{view.learner.grade}</p>
            <div className="grid gap-3 sm:grid-cols-4">
                {[['Learning days this week', `${w.days} of ${w.goal}`], ['Minutes this week', w.minutes], ['Sessions this week', w.sessions], ['Mastered this week', w.mastered]].map(([l, v]) => (
                    <div key={String(l)} className="rounded-2xl bg-white p-4 ring-1 ring-lumora-line"><p className="text-xs font-bold uppercase tracking-wide text-lumora-muted">{l}</p><p className="font-display text-2xl font-extrabold">{v}</p></div>
                ))}
            </div>
            <Card className="space-y-2">
                <h2 className="font-display text-xl font-extrabold">By subject</h2>
                {view.by_subject.length === 0 ? <p className="text-sm text-lumora-muted">No topics started yet.</p> : view.by_subject.map((s) => <p key={s.subject} className="text-sm"><b>{s.subject}</b>: {s.practising} practising · {s.confident} confident · {s.mastered} mastered</p>)}
            </Card>
            <Card className="space-y-2">
                <h2 className="font-display text-xl font-extrabold">Weak skills</h2>
                {view.weak.length === 0 ? <p className="text-sm text-lumora-muted">Nothing weak right now.</p> : <ul className="list-disc space-y-1 pl-5 text-sm">{view.weak.map((x, i) => <li key={i}>{x.title ?? x.topic}{x.skill ? ` · ${x.skill}` : ''}</li>)}</ul>}
            </Card>
            <Card className="space-y-2">
                <h2 className="font-display text-xl font-extrabold">This week's changes</h2>
                {view.mastery_changes.length === 0 ? <p className="text-sm text-lumora-muted">No changes this week.</p> : <ul className="space-y-1 text-sm">{view.mastery_changes.map((m, i) => <li key={i}>{m.title}: {m.from.replace('_', ' ')} → <b>{m.to}</b></li>)}</ul>}
            </Card>
            <p className="text-xs text-lumora-muted">Progress only. Chats, safety details, payments and family contact details are never shown to schools.</p>
        </SchoolLayout>
    );
}
