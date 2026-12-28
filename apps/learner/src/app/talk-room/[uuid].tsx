import { Track } from 'livekit-client';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type TalkQuestionView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * A Career Talk in the app (Sprint 22A), the same rules as the website: the
 * learner's token can't publish, so it is watch and listen only; questions
 * go to the moderator. LiveKit's native modules exist only in store builds;
 * in Expo Go the screen says so instead of crashing.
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

interface Join { url: string; token: string; room: string; ends_at: string; questions: TalkQuestionView[] }

export default function TalkRoomScreen() {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const { uuid, title } = useLocalSearchParams<{ uuid: string; title?: string }>();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}/talks/${uuid}` : null;
  const [join, setJoin] = useState<Join | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [left, setLeft] = useState(false);
  const native = useMemo(loadLiveKit, []);

  useEffect(() => {
    if (!native || !base) return;
    request<{ data: Join }>('POST', `${base}/join`, {}, token).then((r) => setJoin(r.data)).catch((e) => setError(messageOf(e)));
    void native.AudioSession.startAudioSession();
    return () => { void native.AudioSession.stopAudioSession(); };
  }, [native, base, token]);

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/talks'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('talk.title')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>{title ?? t('talk.title')}</Text>
      {!native && <Text style={[styles.body, { color: c.text }]}>{t('room.needsStoreApp')}</Text>}
      {(error || left) && <Text accessibilityRole="alert" style={[styles.body, { color: c.text }]}>{left ? t('talk.left') : error}</Text>}
      {native && join && !left && (
        <native.LiveKitRoom serverUrl={join.url} token={join.token} connect audio={false} video={false} onDisconnected={() => setLeft(true)} onError={(e) => setError(e.message)}>
          <Stage native={native} onLeave={() => setLeft(true)} />
        </native.LiveKitRoom>
      )}
      {base && join && <Questions path={`${base}/questions`} token={token} initial={join.questions} />}
    </WorldScreen>
  );
}

function Stage({ native, onLeave }: { native: LK; onLeave: () => void }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const room = native.useRoomContext();
  const tracks = native.useTracks([Track.Source.ScreenShare, Track.Source.Camera]).filter((x) => native.isTrackReference(x) && !x.publication.isMuted);
  return (
    <View style={{ gap: 10 }}>
      {tracks.length === 0 ? <View style={[styles.tile, { borderColor: c.border, justifyContent: 'center', alignItems: 'center' }]}><Text style={[styles.small, { color: c.textMuted }]}>{t('talk.waiting')}</Text></View>
        : tracks.map((tr) => (
          <View key={`${tr.participant.identity}-${tr.source}`} style={[styles.tile, { borderColor: c.border }]}>
            {native.isTrackReference(tr) && <native.VideoTrack trackRef={tr} style={StyleSheet.absoluteFill} objectFit="contain" />}
            <Text style={styles.caption}>{tr.participant.name}</Text>
          </View>
        ))}
      <Button variant="ghost" label={t('talk.leave')} onPress={() => { void room.disconnect(); onLeave(); }} />
    </View>
  );
}

function Questions({ path, token, initial }: { path: string; token: string | null; initial: TalkQuestionView[] }) {
  const t = useT();
  const tk = (k: string) => t(k as Parameters<typeof t>[0]);
  const { world } = useWorld();
  const c = world.colors;
  const [qs, setQs] = useState(initial);
  const [text, setText] = useState('');
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    const id = setInterval(() => { request<{ data: TalkQuestionView[] }>('GET', path, undefined, token).then((r) => setQs(r.data)).catch(() => undefined); }, 10000);
    return () => clearInterval(id);
  }, [path, token]);
  const send = () => { setError(null); request<{ data: TalkQuestionView[] }>('POST', path, { text }, token).then((r) => { setQs(r.data); setText(''); }).catch((e) => setError(messageOf(e))); };
  return (
    <View style={[styles.card, { borderColor: c.border, backgroundColor: c.surface, borderRadius: world.radius.lg }]}>
      <Text style={[styles.h2, { color: c.text }]}>{t('talk.questions')}</Text>
      {qs.map((q) => <Text key={q.id} style={[styles.small, { color: c.text }]}><Text style={styles.bold}>{q.first_name}:</Text> {q.text}{q.mine || q.status !== 'approved' ? ` (${tk(`talk.q.${q.status}`)})` : ''}</Text>)}
      <TextInput value={text} onChangeText={setText} maxLength={200} multiline accessibilityLabel={t('talk.ask')} placeholder={t('talk.ask')} placeholderTextColor={c.textMuted} style={[styles.input, { borderColor: c.border, color: c.text }]} />
      <Text style={[styles.small, { color: c.textMuted }]}>{t('talk.askHint')}</Text>
      {error && <Text accessibilityRole="alert" style={[styles.small, { color: c.accentText }]}>{error}</Text>}
      <Button label={t('talk.send')} disabled={text.trim().length < 5} onPress={send} />
    </View>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  h2: { fontFamily: fontFamily.heading, fontSize: 20 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 14 },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 18 },
  tile: { aspectRatio: 16 / 9, borderWidth: 1, borderRadius: 18, overflow: 'hidden', backgroundColor: '#0F172A' },
  caption: { position: 'absolute', left: 8, bottom: 8, backgroundColor: 'rgba(255,255,255,0.9)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3, fontFamily: fontFamily.bodyBold, fontSize: 12 },
  card: { borderWidth: 1, padding: 14, gap: 8 },
  input: { borderWidth: 1, borderRadius: 10, padding: 8, minHeight: 60, textAlignVertical: 'top', fontFamily: fontFamily.body, fontSize: 15 },
});
