import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import HqLayout from '../../components/HqLayout';
import TalkStage from '../../components/TalkStage';
import { api, type TalkQuestionView, type TalkView } from '../../lib/api';

/** HQ moderator's live page (Sprint 22A): join the stage and approve or reject questions before the speaker sees them. */
export default function TalkLive({ talk }: { talk: TalkView }) {
    const [joined, setJoined] = useState(false);
    const [qs, setQs] = useState<TalkQuestionView[]>([]);
    useEffect(() => {
        const load = () => { void api<{ data: TalkQuestionView[] }>('GET', `/hq/talks/${talk.uuid}/questions`).then((r) => setQs(r.data)).catch(() => undefined); };
        load();
        const id = setInterval(load, 6000);
        return () => clearInterval(id);
    }, [talk.uuid]);
    const set = async (q: TalkQuestionView, status: string) => setQs((await api<{ data: TalkQuestionView[] }>('PUT', `/hq/talks/questions/${q.id}`, { status })).data);
    const pending = qs.filter((q) => q.status === 'pending');
    return (
        <HqLayout title={`Live · ${talk.title}`}>
            <Link href="/hq/talks" className="text-sm font-bold underline">← Career Talks</Link>
            <div className="mt-3 grid gap-5 lg:grid-cols-[1fr_24rem]">
                <div>
                    {joined ? <TalkStage joinPath={`/hq/talks/${talk.uuid}/join`} host labels={{ connecting: 'Joining…', waiting: 'Waiting for the speaker.', mic: 'Microphone', cam: 'Camera', screen: 'Share screen', leave: 'Leave', left: 'You left the stage.' }} />
                        : <button type="button" onClick={() => setJoined(true)} className="rounded-full bg-lumora-yellow px-5 py-2 font-bold">Join the stage as moderator</button>}
                </div>
                <aside className="space-y-3 rounded-3xl bg-white p-4 ring-1 ring-lumora-line">
                    <h2 className="font-display text-lg font-extrabold">To check ({pending.length})</h2>
                    <ul className="space-y-2">{pending.map((q) => (
                        <li key={q.id} className="rounded-xl bg-amber-50 p-2 text-sm">
                            <b>{q.first_name}:</b> {q.text}
                            <div className="mt-1 flex gap-3 text-xs font-bold"><button type="button" className="underline" onClick={() => void set(q, 'approved')}>Approve</button><button type="button" className="underline" onClick={() => void set(q, 'rejected')}>Reject</button></div>
                        </li>
                    ))}</ul>
                    <h2 className="font-display text-lg font-extrabold">Approved and answered</h2>
                    <ul className="space-y-1 text-sm">{qs.filter((q) => ['approved', 'answered'].includes(q.status)).map((q) => <li key={q.id}>{q.status === 'answered' ? '✓ ' : '• '}<b>{q.first_name}:</b> {q.text}</li>)}</ul>
                </aside>
            </div>
        </HqLayout>
    );
}
