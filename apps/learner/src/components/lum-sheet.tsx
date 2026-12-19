import { AudioQuality, IOSOutputFormat, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder, type RecordingOptions } from 'expo-audio';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View, type ScrollViewInstance } from 'react-native';
import { Lumi } from '@/components/lumi';
import { ApiError, messageOf, request, type LumContext, type LumMessage, type LumReply, type LumStatus } from '@/lib/api';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/** Short voice clips the server can transcribe: AMR-WB on Android, 16 kHz WAV on iPhone (S5-5). */
const VOICE: RecordingOptions = {
  extension: '.wav',
  sampleRate: 16000,
  numberOfChannels: 1,
  bitRate: 256000,
  android: { extension: '.3gp', outputFormat: 'amrwb', audioEncoder: 'amr_wb', sampleRate: 16000 },
  ios: { extension: '.wav', outputFormat: IOSOutputFormat.LINEARPCM, audioQuality: AudioQuality.HIGH, sampleRate: 16000, linearPCMBitDepth: 16, linearPCMIsBigEndian: false, linearPCMIsFloat: false },
  web: {},
};

/** Resizes a photo to 1280 px wide and JPEG-compresses it (under ~300 KB) before upload. */
async function shrink(uri: string): Promise<string> {
  const context = ImageManipulator.manipulate(uri);
  context.resize({ width: 1280 });
  const image = await context.renderAsync();
  const saved = await image.saveAsync({ format: SaveFormat.JPEG, compress: 0.6 });
  return saved.uri;
}

/**
 * Ask Lumi in the app (Sprint 5C), the same flow as the website: type, talk
 * (the words are shown before sending) or send a photo of the question.
 */
export function LumSheet({ visible, onClose, context, title }: { visible: boolean; onClose: () => void; context: LumContext; title?: string }) {
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const little = world.key === 'little';
  const language = learner?.home_language ?? 'en';
  const base = learner ? `/learners/${learner.uuid}/lum` : '';
  const [status, setStatus] = useState<LumStatus | null>(null);
  const [messages, setMessages] = useState<LumMessage[]>([]);
  const [conversation, setConversation] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [input, setInput] = useState<'text' | 'voice'>('text');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [recording, setRecording] = useState(false);
  const [saved, setSaved] = useState(false);
  const recorder = useAudioRecorder(VOICE);
  const scroll = useRef<ScrollViewInstance>(null);

  useEffect(() => {
    if (!visible || !base) return;
    request<{ data: LumStatus }>('GET', base, undefined, token).then((r) => setStatus(r.data)).catch((e) => setError(messageOf(e)));
  }, [visible, base, token]);

  async function send(body: { text?: string; image?: string; input: 'text' | 'voice' | 'photo' }) {
    if (busy || !base) return;
    setBusy(true);
    setError(undefined);
    try {
      const form = new FormData();
      if (body.text) form.append('text', body.text);
      if (body.image) form.append('image', { uri: body.image, name: 'question.jpg', type: 'image/jpeg' } as unknown as Blob);
      form.append('input', body.input);
      if (conversation) form.append('conversation', conversation);
      Object.entries(context).forEach(([k, v]) => v !== undefined && form.append(`context[${k}]`, typeof v === 'boolean' ? (v ? '1' : '0') : String(v)));
      const r = await request<{ data: LumReply }>('POST', `${base}/messages`, form, token);
      setConversation(r.data.conversation);
      setMessages((m) => [...m, r.data.question, r.data.reply]);
      setStatus((s) => (s ? { ...s, remaining_today: r.data.remaining_today } : s));
      setText('');
      setInput('text');
      if (little) void deviceReadAloud.speak(r.data.reply.text, { language });
      setTimeout(() => scroll.current?.scrollToEnd({ animated: true }), 50);
    } catch (e) {
      if (e instanceof ApiError && (e.status === 423 || e.status === 429)) setStatus((s) => (s ? { ...s, available: false, message: e.message } : s));
      else setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  async function photo(fromCamera: boolean) {
    const perm = fromCamera ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) return setError(fromCamera ? 'Lumora needs the camera to read your question.' : 'Lumora needs your photos to read your question.');
    const result = fromCamera ? await ImagePicker.launchCameraAsync({ mediaTypes: 'images', quality: 0.8 }) : await ImagePicker.launchImageLibraryAsync({ mediaTypes: 'images', quality: 0.8 });
    if (result.canceled || !result.assets[0]) return;
    await send({ text: text.trim() || undefined, image: await shrink(result.assets[0].uri), input: 'photo' });
  }

  async function voice() {
    if (recording) {
      await recorder.stop();
      setRecording(false);
      if (!recorder.uri || !base) return;
      setBusy(true);
      try {
        const form = new FormData();
        form.append('audio', { uri: recorder.uri, name: Platform.OS === 'ios' ? 'q.wav' : 'q.3gp', type: Platform.OS === 'ios' ? 'audio/wav' : 'audio/3gpp' } as unknown as Blob);
        form.append('format', Platform.OS === 'ios' ? 'wav' : 'amr-wb');
        const r = await request<{ data: { text: string } }>('POST', `${base}/transcribe`, form, token);
        setText(r.data.text);
        setInput('voice');
      } catch (e) {
        setError(messageOf(e));
      } finally {
        setBusy(false);
      }
      return;
    }
    const perm = await requestRecordingPermissionsAsync();
    if (!perm.granted) return setError('Lumora needs the microphone to hear your question.');
    await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
    await recorder.prepareToRecordAsync();
    recorder.record();
    setRecording(true);
  }

  const closed = status && !status.available;
  const canVoice = status?.voice && status.server_voice;

  return (
    <Modal visible={visible} animationType="slide" presentationStyle="pageSheet" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={[styles.sheet, { backgroundColor: c.background }]}>
        <View style={[styles.header, { borderColor: c.border }]}>
          <Lumi size={44} />
          <View style={{ flex: 1 }}>
            <Text style={[styles.h2, { color: c.text }]}>Ask Lumi</Text>
            <Text style={[styles.small, { color: c.textMuted }]}>{title ?? 'Your learning coach'}{status?.remaining_today != null ? ` · ${status.remaining_today} questions left today` : ''}</Text>
          </View>
          <Pressable accessibilityRole="button" accessibilityLabel="Close" onPress={onClose} style={styles.icon}><Text style={[styles.h2, { color: c.text }]}>×</Text></Pressable>
        </View>

        <ScrollView ref={scroll} contentContainerStyle={styles.list} accessibilityLiveRegion="polite">
          {messages.length === 0 && !closed && (
            <Text style={[styles.body, styles.intro, { backgroundColor: c.accentSoft, color: c.text }]}>
              {context.type === 'item' ? 'Stuck on this question? Tell me what you tried, and I’ll give you a hint.' : little ? 'Hi! Ask me anything about your learning.' : 'Ask about anything in your lessons. You can type, talk or send a photo of the question.'}
            </Text>
          )}
          {messages.map((m) => (
            <View key={m.uuid} style={[styles.bubble, m.role === 'learner' ? { alignSelf: 'flex-end', backgroundColor: c.primary } : { alignSelf: 'flex-start', backgroundColor: c.surface, borderColor: c.border, borderWidth: 1 }]}>
              {m.input === 'photo' && m.role === 'learner' && <Text style={[styles.small, { color: c.onPrimary }]}>📷 Photo</Text>}
              <Text style={[styles.body, { color: m.role === 'learner' ? c.onPrimary : c.text, fontSize: little && m.role === 'lumi' ? 18 : 15 }]}>{m.text}</Text>
              {m.role === 'lumi' && (
                <View style={styles.chips}>
                  {m.sources.map((s) => (
                    <Pressable key={s.topic} accessibilityRole="link" onPress={() => { onClose(); router.push(`/topic/${s.topic}`); }} style={[styles.chip, { backgroundColor: c.accentSoft }]}>
                      <Text style={[styles.small, { color: c.text }]}>From your lesson: {s.title}</Text>
                    </Pressable>
                  ))}
                  {world.key !== 'future' && <Pressable accessibilityRole="button" accessibilityLabel="Read aloud" onPress={() => void deviceReadAloud.speak(m.text, { language })}><Text>🔊</Text></Pressable>}
                </View>
              )}
            </View>
          ))}
          {busy && <ActivityIndicator color={c.primary} />}
          {closed && (
            <View style={[styles.closed, { backgroundColor: c.accentSoft }]}><Lumi size={40} /><Text style={[styles.body, { color: c.text, flex: 1, fontFamily: fontFamily.bodyBold }]}>{status.message}</Text></View>
          )}
          {error && <Text accessibilityRole="alert" style={[styles.body, { color: '#B42318' }]}>{error}</Text>}
        </ScrollView>

        {!closed && (
          <View style={[styles.composer, { borderColor: c.border }]}>
            {input === 'voice' && text !== '' && <Text style={[styles.small, { color: c.textMuted }]}>Check the words, then send.</Text>}
            <TextInput value={text} onChangeText={setText} placeholder={recording ? 'Listening… tap the mic to stop' : 'Type your question'} placeholderTextColor={c.textMuted} multiline maxLength={1500} accessibilityLabel="Your question"
              style={[styles.input, { borderColor: c.border, color: c.text, backgroundColor: c.surface }]} />
            <View style={styles.actions}>
              {canVoice && (
                <Pressable accessibilityRole="button" accessibilityLabel={recording ? 'Stop recording' : 'Ask by voice'} onPress={() => void voice()} style={[styles.round, { backgroundColor: recording ? c.primary : c.accentSoft }]}><Text style={styles.emoji}>🎤</Text></Pressable>
              )}
              <Pressable accessibilityRole="button" accessibilityLabel="Take a photo of the question" onPress={() => void photo(true)} style={[styles.round, { backgroundColor: c.accentSoft }]}><Text style={styles.emoji}>📷</Text></Pressable>
              <Pressable accessibilityRole="button" accessibilityLabel="Choose a photo of the question" onPress={() => void photo(false)} style={[styles.round, { backgroundColor: c.accentSoft }]}><Text style={styles.emoji}>🖼️</Text></Pressable>
              <Pressable accessibilityRole="button" disabled={busy || !text.trim()} onPress={() => void send({ text: text.trim(), input })} style={[styles.send, { backgroundColor: c.primary, opacity: busy || !text.trim() ? 0.4 : 1 }]}>
                <Text style={[styles.sendText, { color: c.onPrimary }]}>Send</Text>
              </Pressable>
            </View>
            {conversation && messages.length > 1 && !saved && (
              <Pressable accessibilityRole="button" onPress={() => void request('POST', `${base}/conversations/${conversation}/save`, {}, token).then(() => setSaved(true)).catch((e) => setError(messageOf(e)))}>
                <Text style={[styles.small, { color: c.textMuted, textDecorationLine: 'underline' }]}>Save this chat (photos are deleted within an hour unless saved)</Text>
              </Pressable>
            )}
            {saved && <Text style={[styles.small, { color: c.textMuted }]}>Saved for 12 months.</Text>}
          </View>
        )}
      </KeyboardAvoidingView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  sheet: { flex: 1 },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, borderBottomWidth: 1 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  small: { fontFamily: fontFamily.bodyBold, fontSize: 12 },
  body: { fontFamily: fontFamily.body, fontSize: 15, lineHeight: 22 },
  icon: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  list: { padding: 16, gap: 10 },
  intro: { padding: 14, borderRadius: 16, overflow: 'hidden' },
  bubble: { maxWidth: '86%', borderRadius: 18, paddingHorizontal: 14, paddingVertical: 10, gap: 6 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 6 },
  chip: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  closed: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 14, borderRadius: 16 },
  composer: { borderTopWidth: 1, padding: 12, gap: 8 },
  input: { borderWidth: 1, borderRadius: 18, paddingHorizontal: 14, paddingVertical: 10, minHeight: 48, maxHeight: 120, fontFamily: fontFamily.body, fontSize: 15 },
  actions: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  round: { width: 48, height: 48, borderRadius: 24, alignItems: 'center', justifyContent: 'center' },
  emoji: { fontSize: 20 },
  send: { flex: 1, height: 48, borderRadius: 24, alignItems: 'center', justifyContent: 'center' },
  sendText: { fontFamily: fontFamily.headingBold, fontSize: 16 },
});
