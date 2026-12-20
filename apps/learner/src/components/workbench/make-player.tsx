import { makeStepDone, wordCount, type MakeDesign } from '@lumora/core';
import { AudioModule, RecordingPresets, setAudioModeAsync, useAudioRecorder, useAudioRecorderState } from 'expo-audio';
import * as ImagePicker from 'expo-image-picker';
import { router } from 'expo-router';
import { useVideoPlayer, VideoView } from 'expo-video';
import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Image, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { API_URL, request, type ChallengeTestReply, type ChallengeView, type MakeEvidence, type WorkbenchResult } from '@/lib/api';
import { celebrate } from '@/components/celebration';
import { fontFamily, useWorld } from '@/theme/world';

type Brief = { make?: Record<string, string>; materials?: Record<string, string>[]; safety?: Record<string, string>; evidence?: { kinds?: string[] } };

/**
 * Make & show in the app (Sprint 10B), the same as the website: camera or
 * gallery photos, a short video (≤ 30 s), a voice note (≤ 60 s), automatic
 * checks with kind reasons, a reflection, and "Share my make".
 */
export function MakePlayer({ c, learnerUuid, token, locale }: { c: ChallengeView; learnerUuid: string; token: string | null; locale: string }) {
  const { world } = useWorld();
  const t = useT();
  const col = world.colors;
  const brief = c.scene as unknown as Brief;
  const kinds = brief.evidence?.kinds ?? ['photo'];
  const [design, setDesign] = useState<MakeDesign>(() => (c.attempt?.design ?? c.start) as MakeDesign);
  const [evidence, setEvidence] = useState<MakeEvidence[]>(c.evidence ?? []);
  const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
  const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
  const [reply, setReply] = useState<ChallengeTestReply | null>(null);
  const [busy, setBusy] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [hints, setHints] = useState<Set<number>>(new Set());
  const recorder = useAudioRecorder(RecordingPresets.HIGH_QUALITY);
  const recState = useAudioRecorderState(recorder);
  const starting = useRef<Promise<string | null> | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const pick = (v?: Record<string, string>) => (v ? v[locale] ?? v.en ?? '' : '');
  const box = { backgroundColor: col.surface, borderColor: col.border, borderRadius: world.radius.lg };
  const auth = token ? { Authorization: `Bearer ${token}` } : undefined;

  const ensure = async (): Promise<string | null> => {
    if (attempt || !c.can_build) return attempt;
    starting.current ??= request<{ data: { uuid: string } }>('POST', `/learners/${learnerUuid}/challenges/${c.uuid}/attempts`, undefined, token).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
    return starting.current;
  };

  useEffect(() => {
    if (!attempt || !evidence.some((e) => e.status === 'checking')) return;
    const id = setInterval(() => {
      request<{ data: MakeEvidence[] }>('GET', `/learners/${learnerUuid}/challenge-attempts/${attempt}/evidence?lang=${locale}`, undefined, token).then((r) => setEvidence(r.data)).catch(() => undefined);
    }, 2500);
    return () => clearInterval(id);
  }, [attempt, evidence, learnerUuid, locale, token]);

  const upload = async (kind: 'photo' | 'video' | 'voice', uri: string, name: string, type: string) => {
    setError(null);
    setUploading(true);
    try {
      const id = await ensure();
      if (!id) return;
      const form = new FormData();
      form.append('kind', kind);
      form.append('file', { uri, name, type } as unknown as Blob);
      const r = await request<{ data: MakeEvidence }>('POST', `/learners/${learnerUuid}/challenge-attempts/${id}/evidence`, form, token);
      setEvidence((list) => [...list, r.data]);
      setResult(null);
      AccessibilityInfo.announceForAccessibility(t('workbench.make.checking'));
    } catch (e) {
      setError((e as { message?: string }).message ?? t('workbench.make.failed'));
    } finally {
      setUploading(false);
    }
  };

  const choose = async (kind: 'photo' | 'video', camera: boolean) => {
    const perm = camera ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) return;
    const options: ImagePicker.ImagePickerOptions = { mediaTypes: kind === 'photo' ? 'images' : 'videos', quality: 0.8, exif: false, videoMaxDuration: 30 };
    const res = camera ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
    const a = res.canceled ? null : res.assets[0];
    if (!a) return;
    if (kind === 'video' && (a.duration ?? 0) > 31_000) { setError(t('workbench.make.tooLong')); return; }
    await upload(kind, a.uri, a.fileName ?? (kind === 'photo' ? 'photo.jpg' : 'video.mp4'), a.mimeType ?? (kind === 'photo' ? 'image/jpeg' : 'video/mp4'));
  };

  const record = async () => {
    if (recState.isRecording) {
      await recorder.stop();
      if (recorder.uri) await upload('voice', recorder.uri, 'voice.m4a', 'audio/mp4');
      return;
    }
    const perm = await AudioModule.requestRecordingPermissionsAsync();
    if (!perm.granted) return;
    await setAudioModeAsync({ playsInSilentMode: true, allowsRecording: true });
    await recorder.prepareToRecordAsync();
    recorder.record({ forDuration: 60 });
  };

  const remove = (e: MakeEvidence) => { request('DELETE', `/learners/${learnerUuid}/evidence/${e.uuid}`, undefined, token).then(() => setEvidence((list) => list.filter((x) => x.uuid !== e.uuid))).catch(() => undefined); };
  const setReflection = (text: string) => {
    const next = { ...design, reflection: text };
    setDesign(next);
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => { void ensure().then((id) => (id ? request('PUT', `/learners/${learnerUuid}/challenge-attempts/${id}`, { design: next }, token) : null)).catch(() => undefined); }, 800);
  };
  const submit = async () => {
    setBusy(true);
    try {
      const id = await ensure();
      if (!id) return;
      const next = { evidence: evidence.filter((e) => e.status === 'passed').map((e) => e.uuid), reflection: design.reflection };
      const r = await request<{ data: ChallengeTestReply }>('POST', `/learners/${learnerUuid}/challenge-attempts/${id}/test`, { design: next }, token);
      celebrate(r.data.celebrate);
      setResult(r.data.result);
      setReply(r.data);
      AccessibilityInfo.announceForAccessibility(r.data.passed ? t('workbench.pass.title') : t('workbench.notyet'));
    } finally {
      setBusy(false);
    }
  };

  const btn = (on = false) => [styles.btn, { borderColor: col.border, backgroundColor: on ? col.accentSoft : col.surface, borderRadius: world.radius.md, minHeight: world.touchTarget }];
  const statusText = (s: string) => (s === 'passed' ? `✓ ${t('workbench.make.passed')}` : s === 'failed' ? t('workbench.make.failed') : t('workbench.make.checking'));

  return (
    <View style={{ gap: 12 }}>
      <View style={[styles.card, box]}>
        {pick(brief.make) !== c.brief && <Text style={[styles.body, { color: col.text }]}>{pick(brief.make)}</Text>}
        {!!brief.materials?.length && (
          <View style={{ gap: 2 }}>
            <Text style={[styles.bold, { color: col.text }]}>{t('workbench.make.materials')}</Text>
            {brief.materials.map((m, i) => <Text key={i} style={[styles.body, { color: col.text }]}>• {pick(m)}</Text>)}
          </View>
        )}
        {!!pick(brief.safety) && <Text style={[styles.small, styles.note, { backgroundColor: col.accentSoft, color: col.text }]}>🦺 {t('workbench.make.safety')}: {pick(brief.safety)}</Text>}
      </View>

      <View style={[styles.card, box]}>
        <Text style={[styles.h2, { color: col.text }]} accessibilityRole="header">{t('workbench.make.show')}</Text>
        <Text style={[styles.small, { color: col.textMuted }]}>🔒 {t('workbench.make.private')}</Text>
        {c.can_build && (
          <View style={styles.wrap}>
            {kinds.includes('photo') && <Pressable accessibilityRole="button" disabled={uploading} onPress={() => void choose('photo', true)} style={btn()}><Text style={[styles.bold, { color: col.text }]}>📷 {t('workbench.make.add.photo')}</Text></Pressable>}
            {kinds.includes('photo') && <Pressable accessibilityRole="button" accessibilityLabel={`${t('workbench.make.add.photo')} 🖼️`} disabled={uploading} onPress={() => void choose('photo', false)} style={btn()}><Text style={[styles.bold, { color: col.text }]}>🖼️</Text></Pressable>}
            {kinds.includes('video') && <Pressable accessibilityRole="button" disabled={uploading} onPress={() => void choose('video', true)} style={btn()}><Text style={[styles.bold, { color: col.text }]}>🎬 {t('workbench.make.add.video')}</Text></Pressable>}
            {kinds.includes('voice') && <Pressable accessibilityRole="button" disabled={uploading} onPress={() => void record()} style={btn(recState.isRecording)}><Text style={[styles.bold, { color: col.text }]}>🎙️ {recState.isRecording ? t('workbench.make.recording') : t('workbench.make.add.voice')}</Text></Pressable>}
          </View>
        )}
        {uploading && <Text style={[styles.bold, { color: col.text }]}>{t('workbench.make.uploading')}</Text>}
        {error && <Text style={[styles.bold, { color: '#B42318' }]} accessibilityRole="alert">{error}</Text>}
        {evidence.map((e) => (
          <View key={e.uuid} style={[styles.item, { borderColor: col.border, borderRadius: world.radius.md }]}>
            {e.kind === 'photo' && <Image source={{ uri: `${API_URL}${e.url}`, headers: auth }} style={styles.media} resizeMode="cover" accessibilityLabel={t('workbench.make.add.photo')} />}
            {e.kind === 'video' && <EvidenceVideo uri={`${API_URL}${e.url}`} headers={auth} />}
            {e.kind === 'voice' && <Text style={[styles.body, { color: col.text }]}>🎙️ {t('workbench.make.voice')}{e.transcript ? `: “${e.transcript}”` : ''}</Text>}
            <View style={styles.row}>
              <Text style={[styles.bold, { color: e.status === 'passed' ? '#2E9E5B' : e.status === 'failed' ? '#C2410C' : col.textMuted, flex: 1 }]} accessibilityLiveRegion="polite">{statusText(e.status)}</Text>
              {c.can_build && <Pressable accessibilityRole="button" onPress={() => remove(e)}><Text style={[styles.small, { color: col.accentText, textDecorationLine: 'underline' }]}>{t('workbench.remove')}</Text></Pressable>}
            </View>
            {!!e.reason && <Text style={[styles.small, { color: col.text }]}>{e.reason}</Text>}
          </View>
        ))}
      </View>

      <View style={[styles.card, box]}>
        <Text style={[styles.h2, { color: col.text }]}>{t('workbench.make.reflection.label')}</Text>
        <TextInput multiline maxLength={600} editable={c.can_build} value={design.reflection} onChangeText={setReflection} accessibilityLabel={t('workbench.make.reflection.label')}
          style={[styles.input, { borderColor: col.border, color: col.text, borderRadius: world.radius.md }]} />
        <Text style={[styles.small, { color: col.textMuted, textAlign: 'right' }]}>{wordCount(design.reflection)}</Text>
      </View>

      <View style={[styles.card, box]}>
        <Text style={[styles.h2, { color: col.text }]} accessibilityRole="header">{t('workbench.steps')}</Text>
        {c.steps.map((s, i) => {
          const done = makeStepDone(design, evidence, s.check as { key: string; min?: number; min_words?: number } | null);
          return (
            <View key={i} style={{ gap: 4 }}>
              <Text style={[styles.bold, { color: col.text }]}>{done ? '✅' : `${i + 1}.`} {s.text}</Text>
              {s.hint !== '' && (hints.has(i) ? <Text style={[styles.small, styles.note, { backgroundColor: col.accentSoft, color: col.text }]}>💡 {s.hint}</Text>
                : <Pressable accessibilityRole="button" onPress={() => { setHints(new Set(hints).add(i)); if (attempt) void request('POST', `/learners/${learnerUuid}/challenge-attempts/${attempt}/hint`, undefined, token).catch(() => undefined); }}>
                    <Text style={[styles.small, { color: col.accentText, textDecorationLine: 'underline', fontFamily: fontFamily.bodyBold }]}>{t('workbench.hint')}</Text>
                  </Pressable>)}
            </View>
          );
        })}
      </View>

      {c.can_build && (
        <Pressable accessibilityRole="button" disabled={busy || !evidence.some((e) => e.status === 'passed')} onPress={() => void submit()}
          style={[styles.primary, { backgroundColor: col.primary, borderRadius: world.radius.md, opacity: busy || !evidence.some((e) => e.status === 'passed') ? 0.5 : 1, minHeight: world.touchTarget + 8 }]}>
          <Text style={[styles.h2, { color: col.onPrimary, textAlign: 'center' }]}>🎨 {t('workbench.make.submit')}</Text>
        </Pressable>
      )}
      {result && !busy && (
        <View style={[styles.card, box, { borderColor: result.passed ? '#2E9E5B' : col.border }]} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: col.text }]}>{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</Text>
          {result.checks.map((x, i) => <Text key={i} style={[styles.small, { color: col.text }]}>{x.passed ? '✅' : '⚠️'} {t(x.message as 'workbench.make.evidence', x.params)}</Text>)}
          {result.passed && (reply?.next ?? c.next) && (
            <Pressable accessibilityRole="button" onPress={() => router.replace(`/build/${reply?.next ?? c.next}`)} style={[styles.primary, { backgroundColor: col.primary, borderRadius: world.radius.md }]}>
              <Text style={[styles.bold, { color: col.onPrimary, textAlign: 'center' }]}>{t('workbench.next')} →</Text>
            </Pressable>
          )}
        </View>
      )}
    </View>
  );
}

export function EvidenceVideo({ uri, headers }: { uri: string; headers?: Record<string, string> }) {
  const player = useVideoPlayer({ uri, headers });
  return <VideoView player={player} nativeControls contentFit="contain" style={styles.media} />;
}

const styles = StyleSheet.create({
  card: { gap: 10, padding: 14, borderWidth: 1 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  item: { gap: 6, padding: 8, borderWidth: 1 },
  media: { width: '100%', aspectRatio: 4 / 3, borderRadius: 10, backgroundColor: '#000' },
  btn: { borderWidth: 1, paddingHorizontal: 14, justifyContent: 'center' },
  primary: { justifyContent: 'center', padding: 12 },
  input: { borderWidth: 1, minHeight: 110, padding: 12, textAlignVertical: 'top', fontFamily: fontFamily.body, fontSize: 15 },
  note: { borderRadius: 12, padding: 8, overflow: 'hidden' },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
});
