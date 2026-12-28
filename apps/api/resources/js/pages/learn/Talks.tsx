import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import TalkStage from '../../components/TalkStage';
import { api, messageOf, type TalkQuestionView, type TalkView } from '../../lib/api';
import { useT } from '../../lib/i18n';

const when = (iso: string) => new Date(iso).toLocaleString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Johannesburg' });

/**
 * Sprint 22A: Career Talks. Register (a grown-up approves under 13), get
 * reminders, then watch live: no camera, microphone or chat. Questions are
 * checked by Lumora before the speaker sees them. Same as the app.
 */
export default function Talks({ learner }: LearnPageProps) {
    const t = useT();
    const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}/talks`;
    const [list, setList] = useState<TalkView[] | null>(null);
    const [live, setLive] = useState<TalkView | null>(null);
    const [error, setError] = useState<string | null>(null);
    const load = () => { void api<{ data: TalkView[] }>('GET', base).then((r) => setList(r.data)).catch((e) => setError(messageOf(e))); };
    useEffect(load, [base]);
    const act = async (talk: TalkView, what: 'register' | 'unregister') => {
        setError(null);
        try { await api('POST', `${base}/${talk.uuid}/${what}`, {}); load(); } catch (e) { setError(messageOf(e)); }
    };
    const watch = async (talk: TalkView) => {
        try { window.open((await api<{ data: { url: string } }>('GET', `${base}/${talk.uuid}/recording`)).data.url, '_blank', 'noopener'); } catch (e) { setError(messageOf(e)); }
    };
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const btn = { background: w.colors.primary, color: w.colors.onPrimary };

    if (live) {
        return (
            <LearnLayout title={live.title} active="explore">
                <button type="button" onClick={() => { setLive(null); load(); }} className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('talk.title')}</button>
                <h1 className="mt-2 font-display text-2xl font-extrabold">{live.title}</h1>
                <p className="text-sm">{t('talk.with', { name: live.speaker.name })}{live.speaker.title ? ` · ${live.speaker.title}` : ''}</p>
                <div className="mt-4 grid gap-5 lg:grid-cols-[1fr_20rem]">
                    <TalkStage joinPath={`${base}/${live.uuid}/join`} host={false} labels={{ connecting: t('talk.connecting'), waiting: t('talk.waiting'), mic: t('talk.mic'), cam: t('talk.cam'), screen: t('talk.screen'), leave: t('talk.leave'), left: t('talk.left') }} />
                    <Questions path={`${base}/${live.uuid}/questions`} colours={w.colors} />
                </div>
            </LearnLayout>
        );
    }

    return (
        <LearnLayout title={t('talk.title')} active="explore">
            <h1 className="font-display text-3xl font-extrabold">🎤 {t('talk.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('talk.intro')}</p>
            {error && <p role="alert" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{error}</p>}
            {list && list.length === 0 && <p className="mt-5 border p-4" style={card}>{t('talk.none')}</p>}
            <div className="mt-5 grid gap-4 md:grid-cols-2">
                {list?.map((x) => (
                    <article key={x.uuid} className="flex flex-col border p-4" style={card}>
                        <span className="self-start rounded-full px-3 py-0.5 text-xs font-bold" style={{ background: x.state === 'live' ? '#FEE4E2' : w.colors.accentSoft }}>{x.state === 'live' ? '🔴 ' : ''}{tk(`talk.state.${x.state}`)}</span>
                        <h2 className="mt-2 font-display text-xl font-extrabold">{x.title}</h2>
                        <p className="text-sm font-bold">{t('talk.with', { name: x.speaker.name })}{x.speaker.title ? ` · ${x.speaker.title}` : ''}{x.speaker.org ? `, ${x.speaker.org}` : ''}</p>
                        <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('talk.at', { when: when(x.starts_at), mins: x.minutes })}</p>
                        <p className="mt-2 flex-1 text-sm">{x.about}</p>
                        {x.careers.length > 0 && <p className="mt-2 text-xs">💼 {x.careers.map((c) => c.title).join(', ')}</p>}
                        {x.sponsor && <p className="mt-2 flex items-center gap-2 text-xs" style={{ color: w.colors.textMuted }}>{x.sponsor.logo && <img src={x.sponsor.logo} alt="" className="h-6 w-auto" />}{t('talk.sponsor', { name: x.sponsor.name })}</p>}
                        <div className="mt-3 flex flex-wrap items-center gap-3">
                            {x.state === 'live' && x.registration === 'registered' && <button type="button" onClick={() => setLive(x)} className="rounded-full px-4 py-1.5 text-sm font-bold" style={btn}>{t('talk.join')}</button>}
                            {x.state !== 'past' && !x.registration && !x.full && <button type="button" onClick={() => void act(x, 'register')} className="rounded-full px-4 py-1.5 text-sm font-bold" style={btn}>{t('talk.register')}</button>}
                            {x.state !== 'past' && !x.registration && x.full && <span className="text-sm font-bold">{t('talk.full')}</span>}
                            {x.registration === 'registered' && x.state === 'upcoming' && <><span className="text-sm font-bold">✓ {t('talk.registered')}</span><button type="button" className="text-xs underline" onClick={() => void act(x, 'unregister')}>{t('talk.unregister')}</button></>}
                            {x.registration === 'awaiting_parent' && <span className="text-sm font-bold">{t('talk.awaiting')}</span>}
                            {x.recording && <button type="button" onClick={() => void watch(x)} className="rounded-full border px-4 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.primary }}>▶ {t('talk.watch')}</button>}
                        </div>
                    </article>
                ))}
            </div>
        </LearnLayout>
    );
}

function Questions({ path, colours }: { path: string; colours: (typeof worlds)['rising']['colors'] }) {
    const t = useT();
    const tk = (k: string) => t(k as Parameters<typeof t>[0]);
    const [qs, setQs] = useState<TalkQuestionView[]>([]);
    const [text, setText] = useState('');
    const [error, setError] = useState<string | null>(null);
    useEffect(() => {
        const load = () => { void api<{ data: TalkQuestionView[] }>('GET', path).then((r) => setQs(r.data)).catch(() => undefined); };
        load();
        const id = setInterval(load, 10000);
        return () => clearInterval(id);
    }, [path]);
    const send = async () => {
        setError(null);
        try { setQs((await api<{ data: TalkQuestionView[] }>('POST', path, { text })).data); setText(''); } catch (e) { setError(messageOf(e)); }
    };
    return (
        <aside className="space-y-3 rounded-2xl border p-4" style={{ borderColor: colours.border, background: colours.surface }}>
            <h2 className="font-display text-lg font-extrabold">{t('talk.questions')}</h2>
            <ul className="max-h-80 space-y-2 overflow-y-auto">
                {qs.map((q) => <li key={q.id} className="rounded-xl p-2 text-sm" style={{ background: colours.backgroundAlt }}><b>{q.first_name}:</b> {q.text}{q.mine || q.status !== 'approved' ? <span className="block text-xs" style={{ color: colours.textMuted }}>{tk(`talk.q.${q.status}`)}</span> : null}</li>)}
            </ul>
            <label className="block text-sm font-bold">{t('talk.ask')}
                <textarea value={text} maxLength={200} rows={2} onChange={(e) => setText(e.target.value)} className="mt-1 block w-full rounded-lg border p-2 font-normal" style={{ borderColor: colours.border }} />
            </label>
            <p className="text-xs" style={{ color: colours.textMuted }}>{t('talk.askHint')}</p>
            {error && <p role="alert" className="text-sm font-bold" style={{ color: colours.accentText }}>{error}</p>}
            <button type="button" disabled={text.trim().length < 5} onClick={() => void send()} className="rounded-full px-4 py-1.5 text-sm font-bold disabled:opacity-50" style={{ background: colours.primary, color: colours.onPrimary }}>{t('talk.send')}</button>
        </aside>
    );
}
