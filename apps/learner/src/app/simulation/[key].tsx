import type { AvatarChoice } from '@lumora/avatar';
import { AudioQuality, IOSOutputFormat, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder, type RecordingOptions } from 'expo-audio';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { AvatarFigure } from '@/components/avatar';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type SimulationChoiceReply, type SimulationFinishReply, type SimulationRunView, type SimulationSayReply, type SimulationTurn, type SimulationView } from '@/lib/api';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';

/** Short voice clips the server can transcribe, the same settings as Lum AI voice. */
const VOICE: RecordingOptions = {
  extension: '.wav',
  sampleRate: 16000,
  numberOfChannels: 1,
  bitRate: 256000,
  android: { extension: '.3gp', outputFormat: 'amrwb', audioEncoder: 'amr_wb', sampleRate: 16000 },
  ios: { extension: '.wav', outputFormat: IOSOutputFormat.LINEARPCM, audioQuality: AudioQuality.HIGH, sampleRate: 16000, linearPCMBitDepth: 16, linearPCMIsBigEndian: false, linearPCMIsFloat: false },
  web: {},
};

/**
 * A career simulation (Sprint 13B), the same as the website: the avatar wears
 * the career outfit, Lumi narrates, decisions get feedback (never a score),
 * characters talk back by voice or text, and finishing earns the outfit.
 */
export default function SimulationScreen() {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const { key } = useLocalSearchParams<{ key: string }>();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale === 'zu' ? 'zu' : 'en';
  const base = learner ? `/learners/${learner.uuid}` : null;
  const avatarWorld = world.key === 'little' ? 'rising' : world.key;
  const [sim, setSim] = useState<SimulationView | null>(null);
  const [missing, setMissing] = useState(false);
  const [run, setRun] = useState<SimulationRunView | null>(null);
  const [scene, setScene] = useState(0);
  const [feedback, setFeedback] = useState<Record<number, SimulationChoiceReply>>({});
  const [turns, setTurns] = useState<Record<number, SimulationTurn[]>>({});
  const [talkDone, setTalkDone] = useState<Record<number, boolean>>({});
  const [left, setLeft] = useState<Record<number, number>>({});
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [recording, setRecording] = useState(false);
  const [reflection, setReflection] = useState('');
  const [finished, setFinished] = useState<SimulationFinishReply | null>(null);
  const [error, setError] = useState<string | null>(null);
  const recorder = useAudioRecorder(VOICE);

  useEffect(() => {
    if (!base || !key) return;
    request<{ data: SimulationView }>('GET', `${base}/simulations/${key}?lang=${locale}`, undefined, token).then((r) => setSim(r.data)).catch(() => setMissing(true));
    return () => deviceReadAloud.stop();
  }, [base, key, token, locale]);

  const speak = (words: string) => void deviceReadAloud.speak(words, { language: locale });
  const start = async () => {
    if (!base || !key) return;
    try {
      const r = await request<{ data: SimulationRunView }>('POST', `${base}/simulations/${key}/runs`, {}, token);
      setRun(r.data);
      setScene(r.data.finished ? 0 : r.data.scene);
      const restored: Record<number, SimulationTurn[]> = {};
      const done: Record<number, boolean> = {};
      Object.entries(r.data.turns).forEach(([k, v]) => { restored[Number(k)] = v; done[Number(k)] = v.some((x) => x.goal); });
      setTurns(restored);
      setTalkDone(done);
    } catch (e) {
      setError(messageOf(e));
    }
  };
  const go = (n: number) => {
    deviceReadAloud.stop();
    setScene(n);
    setError(null);
    if (base && run) request('PUT', `${base}/simulation-runs/${run.uuid}/scene`, { scene: n }, token).catch(() => undefined);
  };
  const choose = async (option: number) => {
    if (!base || !run) return;
    const r = await request<{ data: SimulationChoiceReply }>('POST', `${base}/simulation-runs/${run.uuid}/choices?lang=${locale}`, { scene, option }, token);
    setFeedback({ ...feedback, [scene]: r.data });
    setRun({ ...run, choices: { ...run.choices, [scene]: option } });
  };
  const say = async (input: 'text' | 'voice', said?: string) => {
    const words = (said ?? text).trim();
    if (!base || !run || !words || busy) return;
    setBusy(true);
    setError(null);
    try {
      const r = await request<{ data: SimulationSayReply }>('POST', `${base}/simulation-runs/${run.uuid}/say?lang=${locale}`, { scene, text: words, input }, token);
      const now = new Date().toISOString();
      setTurns({ ...turns, [scene]: [...(turns[scene] ?? []), { who: 'learner', text: r.data.blocked ? '…' : words, at: now }, { who: 'character', text: r.data.reply, at: now, goal: r.data.goal_met, helplines: r.data.helplines }] });
      setLeft({ ...left, [scene]: r.data.turns_left });
      if (r.data.done) setTalkDone({ ...talkDone, [scene]: true });
      setText('');
      if (input === 'voice') speak(r.data.reply);
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  };
  const voice = async () => {
    if (!base) return;
    if (recording) {
      await recorder.stop();
      setRecording(false);
      if (!recorder.uri) return;
      setBusy(true);
      let heard = '';
      try {
        const form = new FormData();
        form.append('audio', { uri: recorder.uri, name: Platform.OS === 'ios' ? 'q.wav' : 'q.3gp', type: Platform.OS === 'ios' ? 'audio/wav' : 'audio/3gpp' } as unknown as Blob);
        form.append('format', Platform.OS === 'ios' ? 'wav' : 'amr-wb');
        heard = (await request<{ data: { text: string } }>('POST', `${base}/lum/transcribe`, form, token)).data.text;
      } catch (e) {
        setError(messageOf(e));
      } finally {
        setBusy(false);
      }
      if (heard) { setText(heard); await say('voice', heard); }
      return;
    }
    const perm = await requestRecordingPermissionsAsync();
    if (!perm.granted) return setError(t('sim.noMic'));
    await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
    await recorder.prepareToRecordAsync();
    recorder.record();
    setRecording(true);
  };
  const finish = async () => {
    if (!base || !run) return;
    setBusy(true);
    try {
      setFinished((await request<{ data: SimulationFinishReply }>('POST', `${base}/simulation-runs/${run.uuid}/finish`, { reflection }, token)).data);
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  };

  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  const s = sim?.scenes[scene];
  const wearing = sim ? (sim.avatar as unknown as AvatarChoice) : null;
  const outfit = sim ? sim.outfit_items.map((i) => i.name).join(', ') : '';
  const canNext = !!s && (s.kind === 'narrate' || (s.kind === 'decide' && feedback[scene] !== undefined) || (s.kind === 'roleplay' && !!talkDone[scene]));
  const button = (label: string, onPress: () => void, primary = true, disabled = false) => (
    <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress}
      style={[styles.button, { backgroundColor: primary ? c.primary : c.accentSoft, minHeight: world.touchTarget, opacity: disabled ? 0.45 : 1 }]}>
      <Text style={[styles.bold, { color: primary ? c.onPrimary : c.text }]}>{label}</Text>
    </Pressable>
  );
  const bubble = (who: 'learner' | 'character', words: string, i: number | string) => (
    <View key={i} style={[styles.bubble, who === 'learner' ? { alignSelf: 'flex-end', backgroundColor: c.accentSoft } : { alignSelf: 'flex-start', backgroundColor: c.backgroundAlt }]}>
      <Text style={[styles.body, { color: c.text }]}>{words}</Text>
      {who === 'character' && <Pressable accessibilityRole="button" onPress={() => speak(words)}><Text style={[styles.small, { color: c.accentText }]}>🔊 {t('sim.listen')}</Text></Pressable>}
    </View>
  );

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/explore'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('sim.back')}</Text>
      </Pressable>
      {missing && <Text style={[styles.bold, { color: c.text }]}>{t('careers.none')}</Text>}
      {sim && wearing && (
        <View style={{ gap: 12 }}>
          <View style={[styles.section, box, styles.row]}>
            <AvatarFigure choice={wearing} world={avatarWorld} size={110} label={t('sim.wearing', { items: outfit })} />
            <View style={{ flex: 1, gap: 4 }}>
              <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{sim.title}</Text>
              <Text style={[styles.small, { color: c.text }]}>{t('sim.wearing', { items: outfit })}</Text>
              {run && !finished && <Text style={[styles.small, { color: c.textMuted }]}>{t('sim.part', { n: scene + 1, total: sim.scenes.length })}</Text>}
            </View>
          </View>

          {!run && !finished && (
            <View style={[styles.section, box]}>
              <Text style={[styles.body, { color: c.text }]}>{sim.summary}</Text>
              <Text style={[styles.small, { color: c.textMuted }]}>{t('sim.minutes', { n: sim.minutes })}</Text>
              {sim.can_play ? button(sim.finished ? t('sim.tryAgain') : t('sim.start'), () => void start()) : <Text style={[styles.small, { color: c.text }]}>{t('sim.watchOnly')}</Text>}
            </View>
          )}

          {run && !finished && s && (
            <View style={[styles.section, box]} accessibilityLiveRegion="polite">
              {!!s.place && <Text style={[styles.place, { color: c.accentText }]}>{s.place.toUpperCase()}</Text>}
              {s.kind === 'roleplay' && (
                <View style={styles.row}>
                  <Text style={[styles.icon, { backgroundColor: c.accentSoft }]}>{s.character.icon}</Text>
                  <View><Text style={[styles.h2, { color: c.text }]}>{s.character.name}</Text><Text style={[styles.small, { color: c.textMuted }]}>{s.character.role}</Text></View>
                </View>
              )}
              {s.kind !== 'roleplay' && <Text style={[styles.lead, { color: c.text }]}>{s.text}</Text>}
              {s.kind !== 'roleplay' && !!s.text && <Pressable accessibilityRole="button" onPress={() => speak(s.text)}><Text style={[styles.bold, { color: c.accentText }]}>🔊 {t('sim.listen')}</Text></Pressable>}

              {s.kind === 'decide' && (
                <View style={{ gap: 8 }}>
                  {s.options.map((o, i) => {
                    const picked = run.choices[String(scene)] === i;
                    return (
                      <Pressable key={i} accessibilityRole="button" accessibilityState={{ selected: picked }} onPress={() => void choose(i)}
                        style={[styles.option, { borderColor: picked ? c.primary : c.border, backgroundColor: picked ? c.accentSoft : c.surface, minHeight: world.touchTarget }]}>
                        <Text style={[styles.bold, { color: c.text }]}>{o}</Text>
                      </Pressable>
                    );
                  })}
                  {feedback[scene] && (
                    <View style={[styles.note, { backgroundColor: c.backgroundAlt }]}>
                      {feedback[scene].best && <Text style={[styles.bold, { color: c.accentText }]}>★ {t('sim.best')}</Text>}
                      <Text style={[styles.body, { color: c.text }]}>{feedback[scene].feedback}</Text>
                      {!feedback[scene].best && <Text style={[styles.small, { color: c.textMuted }]}>{t('sim.changeMind')}</Text>}
                    </View>
                  )}
                </View>
              )}

              {s.kind === 'roleplay' && (
                <View style={{ gap: 8 }}>
                  {bubble('character', s.opening, 'opening')}
                  {(turns[scene] ?? []).map((x, i) => bubble(x.who, x.text, i))}
                  {(turns[scene] ?? []).some((x) => x.helplines) && <Text style={[styles.bold, { color: c.text }]}>{t('sim.helplines')}</Text>}
                  {!talkDone[scene] ? (
                    <View style={{ gap: 8 }}>
                      <Text style={[styles.bold, { color: c.text }]}>{t('sim.yourTurn')}{left[scene] !== undefined ? ` · ${t('sim.turnsLeft', { n: left[scene] })}` : ''}</Text>
                      {sim.voice && button(recording ? `🎤 ${t('sim.listening')}` : `🎤 ${t('sim.speak')}`, () => void voice(), !recording, busy && !recording)}
                      <TextInput value={text} onChangeText={setText} placeholder={t('sim.type')} placeholderTextColor={c.textMuted} maxLength={500} multiline accessibilityLabel={t('sim.type')}
                        style={[styles.input, { borderColor: c.border, color: c.text }]} />
                      {button(t('sim.send'), () => void say('text'), true, busy || !text.trim())}
                    </View>
                  ) : <Text style={[styles.bold, { color: c.accentText }]}>{t('sim.talkDone')}</Text>}
                </View>
              )}

              {s.kind === 'reflect' && (
                <View style={{ gap: 8 }}>
                  <Text style={[styles.bold, { color: c.text }]}>{t('sim.reflect')}</Text>
                  <TextInput value={reflection} onChangeText={setReflection} maxLength={1000} multiline accessibilityLabel={t('sim.reflect')} style={[styles.input, { borderColor: c.border, color: c.text, minHeight: 96 }]} />
                  {button(t('sim.finish'), () => void finish(), true, busy)}
                </View>
              )}
              {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
              <View style={[styles.row, { justifyContent: 'space-between' }]}>
                {button('←', () => go(scene - 1), false, scene === 0)}
                {s.kind !== 'reflect' && button(`${t('sim.next')} →`, () => go(scene + 1), true, !canNext)}
              </View>
            </View>
          )}

          {finished && (
            <View style={[styles.section, box, { alignItems: 'center' }]} accessibilityLiveRegion="polite">
              <Text style={{ fontSize: 48 }}>🎉</Text>
              <Text style={[styles.h1, { color: c.text }]}>{t('sim.finished')}</Text>
              <Text style={[styles.body, { color: c.text, textAlign: 'center' }]}>{finished.earned.length > 0 ? t('sim.earned', { items: finished.earned.map((i) => i.name).join(', ') }) : t('sim.earnedAlready')}</Text>
              {button(t('sim.back'), () => (router.canGoBack() ? router.back() : router.replace('/explore')))}
            </View>
          )}
        </View>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 24 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  lead: { fontFamily: fontFamily.body, fontSize: 17, lineHeight: 25 },
  body: { fontFamily: fontFamily.body, fontSize: 15, lineHeight: 22 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  place: { fontFamily: fontFamily.bodyBold, fontSize: 12, letterSpacing: 1 },
  section: { borderWidth: 1, padding: 14, gap: 10 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  icon: { fontSize: 32, width: 56, height: 56, borderRadius: 28, textAlign: 'center', lineHeight: 56, overflow: 'hidden' },
  option: { borderWidth: 2, borderRadius: 16, padding: 12, justifyContent: 'center' },
  note: { borderRadius: 16, padding: 12, gap: 4 },
  bubble: { maxWidth: '88%', borderRadius: 16, paddingHorizontal: 14, paddingVertical: 10, gap: 4 },
  input: { borderWidth: 1, borderRadius: 16, padding: 12, fontFamily: fontFamily.body, fontSize: 15 },
  button: { borderRadius: 16, paddingHorizontal: 18, justifyContent: 'center', alignItems: 'center' },
});
