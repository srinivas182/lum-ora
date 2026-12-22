import { Room, RoomEvent, Track, type Participant, type RemoteParticipant } from 'livekit-client';
import { useCallback, useEffect, useRef, useState } from 'react';
import { api, messageOf, type LessonRoomJoin } from '../lib/api';
import { tr } from '../lib/i18n';

/**
 * The live lesson room (Sprint 17C, S17-5): video through LiveKit, and a shared
 * whiteboard over the room's data channel. Light theme on purpose (Rising
 * Builders is never dark). The same design and whiteboard protocol as the app.
 */

/** One stroke: colour, width and points normalised to 0..1 so every screen size matches. */
interface Stroke { id: string; c: string; w: number; p: number[] }
type BoardMessage = { t: 'add'; s: Stroke } | { t: 'clear' } | { t: 'hello' };

const COLOURS = ['#17202D', '#E4572E', '#2E86AB', '#3BB273'];
const TOPIC = 'wb';
const enc = new TextEncoder();
/** Splits long strokes so each data message stays well under LiveKit's reliable-packet limit. */
const pieces = (s: Stroke): Stroke[] => {
    const out: Stroke[] = [];
    for (let i = 0; i < s.p.length; i += 598) out.push({ ...s, id: `${s.id}-${i}`, p: s.p.slice(Math.max(0, i - 2), i + 598) });
    return out.length > 0 ? out : [s];
};
const dec = new TextDecoder();

export default function LessonRoom({ joinPath, backHref, title }: { joinPath: string; backHref: string; title: string }) {
    const [room] = useState(() => new Room({ adaptiveStream: true, dynacast: true }));
    const [info, setInfo] = useState<LessonRoomJoin | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [, setTick] = useState(0);
    const [mic, setMic] = useState(true);
    const [cam, setCam] = useState(true);
    const [left, setLeft] = useState(false);
    const [strokes, setStrokes] = useState<Stroke[]>([]);
    const strokesRef = useRef<Stroke[]>([]);
    const rerender = useCallback(() => setTick((n) => n + 1), []);

    const send = useCallback((m: BoardMessage, to?: string[]) => {
        if (room.state !== 'connected') return;
        void room.localParticipant.publishData(enc.encode(JSON.stringify(m)), { reliable: true, topic: TOPIC, destinationIdentities: to });
    }, [room]);

    const addStroke = useCallback((s: Stroke) => {
        strokesRef.current = [...strokesRef.current, s];
        setStrokes(strokesRef.current);
    }, []);

    useEffect(() => {
        let cancelled = false;
        const onData = (payload: Uint8Array, p?: RemoteParticipant, _k?: unknown, topic?: string) => {
            if (topic !== TOPIC) return;
            try {
                const m = JSON.parse(dec.decode(payload)) as BoardMessage;
                if (m.t === 'add') addStroke(m.s);
                if (m.t === 'clear') { strokesRef.current = []; setStrokes([]); }
                // A late joiner says hello; the other side sends what is on the board so far.
                if (m.t === 'hello' && p) strokesRef.current.forEach((s) => pieces(s).forEach((x) => send({ t: 'add', s: x }, [p.identity])));
            } catch { /* ignore malformed board messages */ }
        };
        room.on(RoomEvent.ParticipantConnected, rerender).on(RoomEvent.ParticipantDisconnected, rerender).on(RoomEvent.TrackSubscribed, rerender)
            .on(RoomEvent.TrackUnsubscribed, rerender).on(RoomEvent.TrackMuted, rerender).on(RoomEvent.TrackUnmuted, rerender).on(RoomEvent.LocalTrackPublished, rerender)
            .on(RoomEvent.DataReceived, onData).on(RoomEvent.Disconnected, () => setLeft(true));
        (async () => {
            try {
                const r = await api<{ data: LessonRoomJoin }>('POST', joinPath);
                if (cancelled) return;
                setInfo(r.data);
                await room.connect(r.data.url, r.data.token);
                await room.localParticipant.enableCameraAndMicrophone().catch(() => { setCam(false); setMic(false); });
                send({ t: 'hello' });
                rerender();
            } catch (e) { if (!cancelled) setError(messageOf(e)); }
        })();
        return () => { cancelled = true; room.removeAllListeners(); void room.disconnect(); };
    }, [room, joinPath, addStroke, send, rerender]);

    const participants: Participant[] = [room.localParticipant, ...Array.from(room.remoteParticipants.values())];

    if (error) {
        return (
            <div className="mx-auto max-w-xl space-y-4 rounded-3xl bg-white p-6 ring-1 ring-lumora-line">
                <h1 className="font-display text-2xl font-extrabold">{title}</h1>
                <p role="alert" className="font-semibold">{error}</p>
                <a href={backHref} className="inline-block rounded-full bg-lumora-charcoal px-5 py-2 font-bold text-white">{tr('room.back')}</a>
            </div>
        );
    }
    if (left) {
        return (
            <div className="mx-auto max-w-xl space-y-4 rounded-3xl bg-white p-6 ring-1 ring-lumora-line">
                <h1 className="font-display text-2xl font-extrabold">{tr('room.ended')}</h1>
                <p>{tr('room.endedBody')}</p>
                <a href={backHref} className="inline-block rounded-full bg-lumora-charcoal px-5 py-2 font-bold text-white">{tr('room.back')}</a>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="font-display text-2xl font-extrabold">{title}</h1>
                {info && <Countdown endsAt={info.ends_at} />}
            </div>
            {info?.recorded && <p className="rounded-2xl bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-900 ring-1 ring-amber-200">● {tr('room.recorded')}</p>}
            <div className="grid gap-3 lg:grid-cols-[1fr_320px]">
                <Whiteboard strokes={strokes} onStroke={(s) => { addStroke(s); pieces(s).forEach((x) => send({ t: 'add', s: x })); }} onClear={() => { strokesRef.current = []; setStrokes([]); send({ t: 'clear' }); }} />
                <div className="grid content-start gap-3 sm:grid-cols-2 lg:grid-cols-1">
                    {participants.map((p) => <VideoTile key={p.identity} p={p} local={p === room.localParticipant} />)}
                    {participants.length < 2 && <p className="rounded-2xl bg-white p-4 text-sm text-lumora-muted ring-1 ring-lumora-line">{tr('room.waiting')}</p>}
                </div>
            </div>
            <div className="flex flex-wrap gap-2">
                <button type="button" aria-pressed={!mic} onClick={() => { void room.localParticipant.setMicrophoneEnabled(!mic); setMic(!mic); }} className="rounded-full bg-white px-4 py-2 font-bold ring-1 ring-lumora-line">{mic ? tr('room.mute') : tr('room.unmute')}</button>
                <button type="button" aria-pressed={!cam} onClick={() => { void room.localParticipant.setCameraEnabled(!cam); setCam(!cam); }} className="rounded-full bg-white px-4 py-2 font-bold ring-1 ring-lumora-line">{cam ? tr('room.camOff') : tr('room.camOn')}</button>
                <button type="button" onClick={() => void room.disconnect()} className="rounded-full bg-red-600 px-5 py-2 font-bold text-white">{tr('room.leave')}</button>
            </div>
        </div>
    );
}

function VideoTile({ p, local }: { p: Participant; local: boolean }) {
    const ref = useRef<HTMLVideoElement>(null);
    const audioRef = useRef<HTMLAudioElement>(null);
    const video = p.getTrackPublication(Track.Source.Camera)?.track;
    const audio = p.getTrackPublication(Track.Source.Microphone)?.track;
    useEffect(() => {
        if (!video || !ref.current) return;
        video.attach(ref.current);
        const el = ref.current;
        return () => { video.detach(el); };
    }, [video]);
    useEffect(() => {
        if (local || !audio || !audioRef.current) return;
        audio.attach(audioRef.current);
        const el = audioRef.current;
        return () => { audio.detach(el); };
    }, [audio, local]);
    const role = (() => { try { return (JSON.parse(p.metadata ?? '{}') as { role?: string }).role; } catch { return undefined; } })();
    return (
        <figure className="relative aspect-video overflow-hidden rounded-2xl bg-slate-100 ring-1 ring-lumora-line">
            {video && !video.isMuted ? <video ref={ref} autoPlay playsInline muted={local} className={`h-full w-full object-cover ${local ? '-scale-x-100' : ''}`} /> : (
                <div className="grid h-full place-items-center font-display text-3xl font-extrabold text-lumora-muted">{(p.name ?? '?').slice(0, 1)}</div>
            )}
            {!local && <audio ref={audioRef} autoPlay />}
            <figcaption className="absolute bottom-2 left-2 rounded-full bg-white/90 px-3 py-1 text-xs font-bold">{local ? tr('room.you') : p.name}{role === 'teacher' && !local ? ` · ${tr('room.teacher')}` : ''}</figcaption>
        </figure>
    );
}

function Countdown({ endsAt }: { endsAt: string }) {
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => { const t = setInterval(() => setNow(Date.now()), 15000); return () => clearInterval(t); }, []);
    const mins = Math.max(0, Math.round((new Date(endsAt).getTime() - now) / 60000));
    return <span className="rounded-full bg-white px-3 py-1 text-sm font-bold ring-1 ring-lumora-line">{tr('room.minutesLeft', { n: mins })}</span>;
}

/** A shared whiteboard: pen in four colours, eraser (thick white pen) and clear. */
function Whiteboard({ strokes, onStroke, onClear }: { strokes: Stroke[]; onStroke: (s: Stroke) => void; onClear: () => void }) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const [colour, setColour] = useState(COLOURS[0]);
    const [eraser, setEraser] = useState(false);
    const drawing = useRef<Stroke | null>(null);

    const paint = useCallback((list: Stroke[]) => {
        const c = canvas.current;
        const ctx = c?.getContext('2d');
        if (!c || !ctx) return;
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, c.width, c.height);
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        for (const s of list) {
            ctx.strokeStyle = s.c;
            ctx.lineWidth = s.w * c.width;
            ctx.beginPath();
            for (let i = 0; i < s.p.length; i += 2) {
                const x = s.p[i] * c.width; const y = s.p[i + 1] * c.height;
                if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
            }
            if (s.p.length === 2) ctx.lineTo(s.p[0] * c.width + 0.1, s.p[1] * c.height);
            ctx.stroke();
        }
    }, []);

    useEffect(() => { paint(drawing.current ? [...strokes, drawing.current] : strokes); }, [strokes, paint]);

    const point = (e: React.PointerEvent<HTMLCanvasElement>) => {
        const r = e.currentTarget.getBoundingClientRect();
        return [Math.round(((e.clientX - r.left) / r.width) * 1000) / 1000, Math.round(((e.clientY - r.top) / r.height) * 1000) / 1000];
    };

    return (
        <div className="space-y-2 rounded-3xl bg-white p-3 ring-1 ring-lumora-line">
            <div className="flex flex-wrap items-center gap-2" role="toolbar" aria-label={tr('room.board')}>
                {COLOURS.map((c) => (
                    <button key={c} type="button" aria-label={`${tr('room.pen')} ${c}`} aria-pressed={!eraser && colour === c} onClick={() => { setColour(c); setEraser(false); }}
                        className={`h-8 w-8 rounded-full ring-2 ${!eraser && colour === c ? 'ring-lumora-charcoal ring-offset-2' : 'ring-transparent'}`} style={{ background: c }} />
                ))}
                <button type="button" aria-pressed={eraser} onClick={() => setEraser(!eraser)} className={`rounded-full px-3 py-1 text-sm font-bold ring-1 ${eraser ? 'bg-lumora-yellow/50 ring-lumora-charcoal' : 'ring-lumora-line'}`}>{tr('room.eraser')}</button>
                <button type="button" onClick={onClear} className="rounded-full px-3 py-1 text-sm font-bold ring-1 ring-lumora-line">{tr('room.clear')}</button>
            </div>
            <canvas ref={canvas} width={1280} height={720} aria-label={tr('room.board')} className="aspect-video w-full touch-none rounded-2xl ring-1 ring-lumora-line"
                onPointerDown={(e) => { e.currentTarget.setPointerCapture(e.pointerId); drawing.current = { id: crypto.randomUUID(), c: eraser ? '#FFFFFF' : colour, w: eraser ? 0.03 : 0.004, p: point(e) }; paint([...strokes, drawing.current]); }}
                onPointerMove={(e) => { if (!drawing.current) return; drawing.current.p.push(...point(e)); paint([...strokes, drawing.current]); }}
                onPointerUp={() => { const s = drawing.current; drawing.current = null; if (s) onStroke(s); }}
                onPointerCancel={() => { drawing.current = null; paint(strokes); }} />
        </div>
    );
}
