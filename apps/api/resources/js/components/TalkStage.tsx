import { Room, RoomEvent, Track, type Participant, type TrackPublication } from 'livekit-client';
import { useCallback, useEffect, useRef, useState } from 'react';
import { api, messageOf } from '../lib/api';

interface Join { url: string; token: string; room: string; ends_at: string }

/**
 * The Career Talk stage (Sprint 22A). Viewers watch and listen only: their
 * token cannot publish, so there is no camera, microphone or chat for
 * learners. The speaker and the moderator (host = true) publish camera,
 * microphone and screen. Light theme. The app uses the same rules.
 */
export default function TalkStage({ joinPath, host, labels }: { joinPath: string; host: boolean; labels: { connecting: string; waiting: string; mic: string; cam: string; screen: string; leave: string; left: string } }) {
    const [room] = useState(() => new Room({ adaptiveStream: true, dynacast: true }));
    const [error, setError] = useState<string | null>(null);
    const [ready, setReady] = useState(false);
    const [left, setLeft] = useState(false);
    const [mic, setMic] = useState(true);
    const [cam, setCam] = useState(true);
    const [screen, setScreen] = useState(false);
    const [, setTick] = useState(0);
    const rerender = useCallback(() => setTick((n) => n + 1), []);

    useEffect(() => {
        let cancelled = false;
        room.on(RoomEvent.ParticipantConnected, rerender).on(RoomEvent.ParticipantDisconnected, rerender).on(RoomEvent.TrackSubscribed, rerender).on(RoomEvent.TrackUnsubscribed, rerender)
            .on(RoomEvent.TrackMuted, rerender).on(RoomEvent.TrackUnmuted, rerender).on(RoomEvent.LocalTrackPublished, rerender).on(RoomEvent.LocalTrackUnpublished, rerender).on(RoomEvent.Disconnected, () => setLeft(true));
        (async () => {
            try {
                const r = await api<{ data: Join }>('POST', joinPath);
                if (cancelled) return;
                await room.connect(r.data.url, r.data.token);
                if (host) await room.localParticipant.enableCameraAndMicrophone().catch(() => { setCam(false); setMic(false); });
                setReady(true);
            } catch (e) { if (!cancelled) setError(messageOf(e)); }
        })();
        return () => { cancelled = true; room.removeAllListeners(); void room.disconnect(); };
    }, [room, joinPath, host, rerender]);

    if (error) return <p role="alert" className="rounded-2xl bg-amber-50 p-4 font-bold ring-1 ring-amber-200">{error}</p>;
    if (left) return <p className="rounded-2xl bg-white p-4 ring-1 ring-lumora-line">{labels.left}</p>;
    if (!ready) return <p className="rounded-2xl bg-white p-4 ring-1 ring-lumora-line">{labels.connecting}</p>;

    // Only people who publish are on stage: the speaker, the moderator, and their screens.
    const people: Participant[] = [...(host ? [room.localParticipant] : []), ...Array.from(room.remoteParticipants.values())];
    const tiles = people.flatMap((p) => [Track.Source.ScreenShare, Track.Source.Camera].map((src) => ({ p, src, pub: p.getTrackPublication(src) })).filter((x) => x.pub?.track && !x.pub.isMuted));
    const audio = people.filter((p) => p !== room.localParticipant).map((p) => p.getTrackPublication(Track.Source.Microphone)).filter((x): x is TrackPublication => !!x?.track);

    return (
        <div className="space-y-3">
            {tiles.length === 0 ? <div className="grid aspect-video place-items-center rounded-3xl bg-slate-100 font-bold text-lumora-muted ring-1 ring-lumora-line">{labels.waiting}</div> : (
                <div className={`grid gap-3 ${tiles.length > 1 ? 'md:grid-cols-[2fr_1fr]' : ''}`}>
                    {tiles.map(({ p, src, pub }) => <Tile key={`${p.identity}-${src}`} pub={pub as TrackPublication} name={p.name ?? ''} local={p === room.localParticipant && src === Track.Source.Camera} />)}
                </div>
            )}
            {audio.map((a) => <Audio key={a.trackSid} pub={a} />)}
            <div className="flex flex-wrap gap-2">
                {host && <button type="button" aria-pressed={mic} onClick={() => { void room.localParticipant.setMicrophoneEnabled(!mic); setMic(!mic); }} className="rounded-full bg-white px-4 py-2 text-sm font-bold ring-1 ring-lumora-line">{mic ? '🎙️' : '🔇'} {labels.mic}</button>}
                {host && <button type="button" aria-pressed={cam} onClick={() => { void room.localParticipant.setCameraEnabled(!cam); setCam(!cam); }} className="rounded-full bg-white px-4 py-2 text-sm font-bold ring-1 ring-lumora-line">{cam ? '📷' : '🚫'} {labels.cam}</button>}
                {host && <button type="button" aria-pressed={screen} onClick={() => { void room.localParticipant.setScreenShareEnabled(!screen).then(() => setScreen(!screen)).catch(() => undefined); }} className="rounded-full bg-white px-4 py-2 text-sm font-bold ring-1 ring-lumora-line">🖥️ {labels.screen}</button>}
                <button type="button" onClick={() => void room.disconnect()} className="rounded-full bg-lumora-charcoal px-4 py-2 text-sm font-bold text-white">{labels.leave}</button>
            </div>
        </div>
    );
}

function Tile({ pub, name, local }: { pub: TrackPublication; name: string; local: boolean }) {
    const ref = useRef<HTMLVideoElement>(null);
    useEffect(() => {
        const t = pub.track;
        if (!t || !ref.current) return;
        t.attach(ref.current);
        const el = ref.current;
        return () => { t.detach(el); };
    }, [pub.track]);
    return (
        <figure className="relative aspect-video overflow-hidden rounded-3xl bg-slate-900 ring-1 ring-lumora-line">
            <video ref={ref} autoPlay playsInline muted className={`h-full w-full object-contain ${local ? '-scale-x-100' : ''}`} />
            <figcaption className="absolute bottom-2 left-2 rounded-full bg-white/90 px-3 py-1 text-xs font-bold">{name}</figcaption>
        </figure>
    );
}

function Audio({ pub }: { pub: TrackPublication }) {
    const ref = useRef<HTMLAudioElement>(null);
    useEffect(() => {
        const t = pub.track;
        if (!t || !ref.current) return;
        t.attach(ref.current);
        const el = ref.current;
        return () => { t.detach(el); };
    }, [pub.track]);
    return <audio ref={ref} autoPlay />;
}
