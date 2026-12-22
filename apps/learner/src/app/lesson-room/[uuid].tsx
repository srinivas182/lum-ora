import { Track } from 'livekit-client';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { PanResponder, Pressable, StyleSheet, Text, View, type LayoutChangeEvent } from 'react-native';
import Svg, { Path, Rect } from 'react-native-svg';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type LessonRoomJoin } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * The live lesson room in the app (Sprint 17C, S17-5), the same design and
 * whiteboard protocol as the website: LiveKit video, a shared whiteboard over
 * the data channel (topic "wb"), and a recording notice. Learners open it from
 * Ask a teacher (`?learner=<uuid>`); teachers from Teach on Lumora (`?as=teacher`).
 *
 * LiveKit's native modules exist only in the store builds; in Expo Go the
 * screen explains that and points to the website instead of crashing.
 */

type LK = typeof import('@livekit/react-native');
let lk: LK | null | undefined;
function loadLiveKit(): LK | null {
  if (lk !== undefined) return lk;
  try {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    lk = require('@livekit/react-native') as LK;
    lk.registerGlobals();
  } catch {
    lk = null;
  }
  return lk;
}

interface Stroke { id: string; c: string; w: number; p: number[] }
type BoardMessage = { t: 'add'; s: Stroke } | { t: 'clear' } | { t: 'hello' };
const COLOURS = ['#17202D', '#E4572E', '#2E86AB', '#3BB273'];
const enc = new TextEncoder();
const dec = new TextDecoder();
const pieces = (s: Stroke): Stroke[] => {
  const out: Stroke[] = [];
  for (let i = 0; i < s.p.length; i += 598) out.push({ ...s, id: `${s.id}-${i}`, p: s.p.slice(Math.max(0, i - 2), i + 598) });
  return out.length > 0 ? out : [s];
};

export default function LessonRoomScreen() {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const { uuid, learner, as } = useLocalSearchParams<{ uuid: string; learner?: string; as?: string }>();
  const { learnerToken, guardianToken } = useSession();
  const teacher = as === 'teacher';
  const token = teacher ? guardianToken : learnerToken ?? guardianToken;
  const [join, setJoin] = useState<LessonRoomJoin | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [left, setLeft] = useState(false);
  const native = useMemo(loadLiveKit, []);

  useEffect(() => {
    if (!native) return;
    const path = teacher ? `/teacher/lessons/${uuid}/join` : `/learners/${learner}/lessons/${uuid}/join`;
    request<{ data: LessonRoomJoin }>('POST', path, {}, token).then((r) => setJoin(r.data)).catch((e) => setError(messageOf(e)));
    void native.AudioSession.startAudioSession();
    return () => { void native.AudioSession.stopAudioSession(); };
  }, [native, teacher, uuid, learner, token]);

  const back = () => (router.canGoBack() ? router.back() : router.replace(teacher ? '/teach' : '/teachers'));
  const message = !native ? t('room.needsStoreApp') : left ? t('room.endedBody') : error;

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={back} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('room.back')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>{left ? t('room.ended') : t('room.title')}</Text>
      {message ? <Text accessibilityRole="alert" style={[styles.body, { color: c.text }]}>{message}</Text> : null}
      {native && join && !left && (
        <native.LiveKitRoom serverUrl={join.url} token={join.token} connect audio video onDisconnected={() => setLeft(true)} onError={(e) => setError(e.message)}>
          <RoomBody native={native} join={join} onLeave={() => setLeft(true)} />
        </native.LiveKitRoom>
      )}
    </WorldScreen>
  );
}

function RoomBody({ native, join, onLeave }: { native: LK; join: LessonRoomJoin; onLeave: () => void }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const room = native.useRoomContext();
  const tracks = native.useTracks([Track.Source.Camera]);
  const { isMicrophoneEnabled, isCameraEnabled, localParticipant } = native.useLocalParticipant();
  const [strokes, setStrokes] = useState<Stroke[]>([]);
  const strokesRef = useRef<Stroke[]>([]);
  const add = useCallback((s: Stroke) => { strokesRef.current = [...strokesRef.current, s]; setStrokes(strokesRef.current); }, []);
  const { send } = native.useDataChannel('wb', (msg) => {
    try {
      const m = JSON.parse(dec.decode(msg.payload)) as BoardMessage;
      if (m.t === 'add') add(m.s);
      if (m.t === 'clear') { strokesRef.current = []; setStrokes([]); }
      if (m.t === 'hello' && msg.from) strokesRef.current.forEach((s) => pieces(s).forEach((x) => void send(enc.encode(JSON.stringify({ t: 'add', s: x })), { reliable: true, destinationIdentities: [msg.from!.identity] })));
    } catch { /* ignore malformed board messages */ }
  });
  const post = useCallback((m: BoardMessage) => void send(enc.encode(JSON.stringify(m)), { reliable: true }), [send]);
  const hello = useRef(false);
  useEffect(() => { if (!hello.current && room.state === 'connected') { hello.current = true; post({ t: 'hello' }); } });

  return (
    <View style={{ gap: 12 }}>
      {join.recorded && <Text style={[styles.small, styles.notice]}>● {t('room.recorded')}</Text>}
      <View style={styles.tiles}>
        {tracks.map((tr) => (
          <View key={tr.participant.identity} style={[styles.tile, { borderColor: c.border }]}>
            {native.isTrackReference(tr) && !tr.publication.isMuted
              ? <native.VideoTrack trackRef={tr} style={StyleSheet.absoluteFill} objectFit="cover" mirror={tr.participant.isLocal} />
              : <Text style={[styles.initial, { color: c.textMuted }]}>{(tr.participant.name ?? '?').slice(0, 1)}</Text>}
            <Text style={styles.caption}>{tr.participant.isLocal ? t('room.you') : tr.participant.name}</Text>
          </View>
        ))}
        {tracks.length < 2 && <Text style={[styles.small, { color: c.textMuted }]}>{t('room.waiting')}</Text>}
      </View>
      <Board strokes={strokes} onStroke={(s) => { add(s); pieces(s).forEach((x) => post({ t: 'add', s: x })); }} onClear={() => { strokesRef.current = []; setStrokes([]); post({ t: 'clear' }); }} />
      <View style={styles.row}>
        <Pressable accessibilityRole="button" accessibilityState={{ selected: !isMicrophoneEnabled }} onPress={() => void localParticipant.setMicrophoneEnabled(!isMicrophoneEnabled)} style={[styles.pill, { borderColor: c.border, backgroundColor: c.surface }]}>
          <Text style={[styles.bold, { color: c.text }]}>{isMicrophoneEnabled ? t('room.mute') : t('room.unmute')}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityState={{ selected: !isCameraEnabled }} onPress={() => void localParticipant.setCameraEnabled(!isCameraEnabled)} style={[styles.pill, { borderColor: c.border, backgroundColor: c.surface }]}>
          <Text style={[styles.bold, { color: c.text }]}>{isCameraEnabled ? t('room.camOff') : t('room.camOn')}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" onPress={() => { void room.disconnect(); onLeave(); }} style={[styles.pill, { backgroundColor: '#D92D20', borderColor: '#D92D20' }]}>
          <Text style={[styles.bold, { color: '#FFFFFF' }]}>{t('room.leave')}</Text>
        </Pressable>
      </View>
    </View>
  );
}

/** The shared whiteboard: the same normalised strokes as the website (16:9). */
function Board({ strokes, onStroke, onClear }: { strokes: Stroke[]; onStroke: (s: Stroke) => void; onClear: () => void }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const [size, setSize] = useState({ w: 1, h: 1 });
  const [colour, setColour] = useState(COLOURS[0]);
  const [eraser, setEraser] = useState(false);
  const [live, setLive] = useState<Stroke | null>(null);
  const cur = useRef<Stroke | null>(null);
  const opts = useRef({ colour, eraser, size, onStroke });
  opts.current = { colour, eraser, size, onStroke };
  const pt = (x: number, y: number) => [Math.round((x / opts.current.size.w) * 1000) / 1000, Math.round((y / opts.current.size.h) * 1000) / 1000];
  const pan = useMemo(() => PanResponder.create({
    onStartShouldSetPanResponder: () => true,
    onMoveShouldSetPanResponder: () => true,
    onPanResponderGrant: (e) => { cur.current = { id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`, c: opts.current.eraser ? '#FFFFFF' : opts.current.colour, w: opts.current.eraser ? 0.03 : 0.004, p: pt(e.nativeEvent.locationX, e.nativeEvent.locationY) }; setLive({ ...cur.current }); },
    onPanResponderMove: (e) => { if (!cur.current) return; cur.current.p.push(...pt(e.nativeEvent.locationX, e.nativeEvent.locationY)); setLive({ ...cur.current, p: [...cur.current.p] }); },
    onPanResponderRelease: () => { const s = cur.current; cur.current = null; setLive(null); if (s) opts.current.onStroke(s); },
    onPanResponderTerminate: () => { cur.current = null; setLive(null); },
  }), []); // eslint-disable-line react-hooks/exhaustive-deps
  const d = (s: Stroke) => {
    let out = '';
    for (let i = 0; i < s.p.length; i += 2) out += `${i === 0 ? 'M' : 'L'}${(s.p[i] * 1000).toFixed(1)} ${(s.p[i + 1] * 562.5).toFixed(1)} `;
    return s.p.length === 2 ? `${out}l0.1 0` : out;
  };
  return (
    <View style={{ gap: 8 }}>
      <View style={styles.row} accessibilityRole="toolbar" accessibilityLabel={t('room.board')}>
        {COLOURS.map((k) => (
          <Pressable key={k} accessibilityRole="button" accessibilityLabel={`${t('room.pen')} ${k}`} accessibilityState={{ selected: !eraser && colour === k }} onPress={() => { setColour(k); setEraser(false); }}
            style={[styles.swatch, { backgroundColor: k, borderColor: !eraser && colour === k ? c.text : 'transparent' }]} />
        ))}
        <Pressable accessibilityRole="button" accessibilityState={{ selected: eraser }} onPress={() => setEraser(!eraser)} style={[styles.pill, { borderColor: eraser ? c.text : c.border, backgroundColor: eraser ? c.accentSoft : c.surface }]}>
          <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{t('room.eraser')}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" onPress={onClear} style={[styles.pill, { borderColor: c.border, backgroundColor: c.surface }]}>
          <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{t('room.clear')}</Text>
        </Pressable>
      </View>
      <View accessibilityLabel={t('room.board')} onLayout={(e: LayoutChangeEvent) => setSize({ w: e.nativeEvent.layout.width, h: e.nativeEvent.layout.height })} style={[styles.board, { borderColor: c.border }]} {...pan.panHandlers}>
        <Svg width="100%" height="100%" viewBox="0 0 1000 562.5" pointerEvents="none">
          <Rect x={0} y={0} width={1000} height={562.5} fill="#FFFFFF" />
          {[...strokes, ...(live ? [live] : [])].map((s) => <Path key={s.id} d={d(s)} stroke={s.c} strokeWidth={s.w * 1000} strokeLinecap="round" strokeLinejoin="round" fill="none" />)}
        </Svg>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  notice: { backgroundColor: '#FFFAEB', color: '#7A2E0E', padding: 10, borderRadius: 12, fontFamily: fontFamily.bodyBold },
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tile: { width: '48%', aspectRatio: 4 / 3, borderRadius: 16, borderWidth: 1, overflow: 'hidden', backgroundColor: '#F2F4F7', alignItems: 'center', justifyContent: 'center' },
  initial: { fontFamily: fontFamily.heading, fontSize: 32 },
  caption: { position: 'absolute', left: 8, bottom: 8, backgroundColor: 'rgba(255,255,255,0.9)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3, fontFamily: fontFamily.bodyBold, fontSize: 12, color: '#17202D' },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 9 },
  swatch: { width: 32, height: 32, borderRadius: 16, borderWidth: 3 },
  board: { width: '100%', aspectRatio: 16 / 9, borderWidth: 1, borderRadius: 16, overflow: 'hidden' },
});
