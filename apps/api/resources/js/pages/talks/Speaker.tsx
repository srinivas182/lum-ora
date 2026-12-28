import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import TalkStage from '../../components/TalkStage';
import { Logo } from '../../components/ui';
import { api, type TalkQuestionView, type TalkView } from '../../lib/api';

const LABELS = { connecting: 'Joining…', waiting: 'Your camera will show here.', mic: 'Microphone', cam: 'Camera', screen: 'Share screen', leave: 'Leave', left: 'You left the talk. You can join again while it is open.' };

/** The Career Talk speaker page (Sprint 22A): private link, website only, camera, microphone and screen, and the approved questions. */
export default function Speaker({ token, talk, opens_minutes }: { token: string; talk: TalkView; opens_minutes: number }) {
    const [joined, setJoined] = useState(false);
    const [qs, setQs] = useState<TalkQuestionView[]>([]);
    const base = `/talks/speak/${token}`;
    useEffect(() => {
        if (!joined) return;
        const load = () => { void api<{ data: TalkQuestionView[] }>('GET', `${base}/questions`).then((r) => setQs(r.data)).catch(() => undefined); };
        load();
        const id = setInterval(load, 8000);
        return () => clearInterval(id);
    }, [joined, base]);
    const when = new Date(talk.starts_at).toLocaleString('en-ZA', { dateStyle: 'full', timeStyle: 'short', timeZone: 'Africa/Johannesburg' });
    return (
        <>
            <Head title={`Speaker · ${talk.title}`} />
            <div className="min-h-screen bg-lumora-canvas">
                <header className="border-b border-lumora-line bg-white"><div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-5"><Logo size={30} /><span className="font-display font-extrabold">Career Talk · speaker</span></div></header>
                <main className="mx-auto max-w-6xl space-y-5 px-5 py-8">
                    <div>
                        <h1 className="font-display text-3xl font-extrabold">{talk.title}</h1>
                        <p className="text-lumora-muted">{when} · {talk.minutes} minutes · ages {talk.age_from}–{talk.age_to}</p>
                    </div>
                    {!joined ? (
                        <div className="max-w-2xl space-y-3 rounded-3xl bg-white p-5 ring-1 ring-lumora-line">
                            <p>Thank you for speaking, {talk.speaker.name}. Learners watch and listen only; they can’t turn on cameras or chat. They send questions, a Lumora moderator checks them, and you’ll see the approved ones here. The talk is recorded.</p>
                            <ul className="list-disc space-y-1 pl-5 text-sm">
                                <li>Please don’t share personal phone numbers, emails or social media.</li>
                                <li>Keep it about your work, your path, and the subjects that helped.</li>
                                <li>The room opens {opens_minutes} minutes before the start. Test your camera and microphone when you join.</li>
                            </ul>
                            <button type="button" onClick={() => setJoined(true)} className="rounded-full bg-lumora-yellow px-5 py-2 font-bold">Join the talk</button>
                        </div>
                    ) : (
                        <div className="grid gap-5 lg:grid-cols-[1fr_22rem]">
                            <TalkStage joinPath={`${base}/join`} host labels={LABELS} />
                            <aside className="space-y-2 rounded-3xl bg-white p-4 ring-1 ring-lumora-line">
                                <h2 className="font-display text-lg font-extrabold">Approved questions</h2>
                                {qs.length === 0 && <p className="text-sm text-lumora-muted">Questions appear here once the moderator approves them.</p>}
                                <ul className="space-y-2">{qs.map((q) => (
                                    <li key={q.id} className={`rounded-xl p-2 text-sm ${q.status === 'answered' ? 'bg-slate-50 text-lumora-muted' : 'bg-lumora-yellow/20'}`}>
                                        <b>{q.first_name}:</b> {q.text}
                                        {q.status === 'approved' && <button type="button" className="mt-1 block text-xs font-bold underline" onClick={() => void api<{ data: TalkQuestionView[] }>('POST', `${base}/questions/${q.id}/answered`, {}).then((r) => setQs(r.data))}>Mark answered</button>}
                                    </li>
                                ))}</ul>
                            </aside>
                        </div>
                    )}
                </main>
            </div>
        </>
    );
}
