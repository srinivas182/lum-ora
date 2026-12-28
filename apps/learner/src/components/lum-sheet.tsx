import { AudioQuality, IOSOutputFormat, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder, type RecordingOptions } from 'expo-audio';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View, type ScrollViewInstance } from 'react-native';
import { speakable } from '@lumora/core';
import { Lumi } from '@/components/lumi';
import { RichText } from '@/components/rich-text';
import { ApiError, messageOf, request, type LumContext, type LumMessage, type LumReply, type LumStatus, type LumTool } from '@/lib/api';
import { handoff as handoffStore, type Handoff } from '@/lib/handoff';
import { deviceReadAloud, speakReply, VOICE_NAMES } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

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

const TOOLS = (): { key: LumTool; label: string; ask: string }[] => [
  { key: 'summarise', label: tr('ui.summarise'), ask: tr('ui.summarise-this-lesson-for-me') },
  { key: 'quiz', label: 'Quiz me', ask: tr('ui.quiz-me-on-this-topic') },
  { key: 'explain_differently', label: tr('ui.explain-differently'), ask: tr('ui.explain-this-in-a-different-way') },
  { key: 'flashcards', label: tr('ui.flashcards'), ask: tr('ui.make-flashcards-for-this-topic') },
];
const REASONS = () => [
  { key: 'wrong', label: tr('ui.something-is-wrong') }, { key: 'confusing', label: tr('ui.confusing') }, { key: 'too_long', label: tr('ui.too-long') }, { key: 'not_helpful', label: tr('ui.not-helpful') }, { key: 'unkind', label: tr('ui.not-kind') },
];

/**
 * Lum AI chat in the app (Sprints 5C and 6A), the same per-world design as the
 * website: Sunny Clay talks and offers picture answers (no typing needed),
 * Sunrise Trail suggests questions and shows the lesson card, The Studio adds
 * study tools and formatting. Checked replies are revealed word by word; Stop
 * ends a reply at once.
 */
export function LumSheet({ visible, onClose, context, title, lesson, explain }: {
  visible: boolean; onClose: () => void; context: LumContext; title?: string; lesson?: { title: string; text: string; topic: string } | null;
  /** "Explain this" (Sprint 6B): open straight into an explanation of the question or the learner's own answer. */
  explain?: { item: string; response: unknown | null } | null;
}) {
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
  const [handoffDraft, setHandoffDraft] = useState<Handoff | null>(null);
  const [asked, setAsked] = useState(false);
  const [reveal, setReveal] = useState<{ uuid: string; words: number } | null>(null);
  const [reasonFor, setReasonFor] = useState<string | null>(null);
  const [typing, setTyping] = useState(!little);
  const [showLesson, setShowLesson] = useState(false);
  // Sprint 24A: the learner's chosen voice language joins English and isiZulu.
  const voiceLanguage = learner?.voice_language ?? null;
  const [lang, setLang] = useState<string>(voiceLanguage ?? (learner?.home_language === 'zu' ? 'zu' : 'en'));
  const langs = ['en', 'zu', ...(voiceLanguage && !['en', 'zu'].includes(voiceLanguage) ? [voiceLanguage] : [])];
  const sayReply = (m: { uuid: string; text: string }, language: string) => learner ? speakReply({ learnerUuid: learner.uuid, token, message: m.uuid, text: speakable(m.text), language }) : Promise.resolve();
  const lastExplain = useRef<{ item: string; response: unknown | null } | null>(null);
  const pending = useRef(0);
  const studio = world.key === 'future';
  const hasTopic = context.type !== 'free';

  useEffect(() => {
    if (!reveal) return;
    const msg = messages.find((m) => m.uuid === reveal.uuid);
    const total = msg ? msg.text.split(/(\s+)/).length : 0;
    if (reveal.words >= total) { setReveal(null); return; }
    const t = setTimeout(() => setReveal((r) => (r ? { ...r, words: r.words + 3 } : r)), 35);
    return () => clearTimeout(t);
  }, [reveal, messages]);

  function stop() {
    pending.current++;
    setBusy(false);
    setReveal(null);
    deviceReadAloud.stop();
  }

  async function rate(m: LumMessage, feedback: 'up' | 'down', reason?: string) {
    setMessages((all) => all.map((x) => (x.uuid === m.uuid ? { ...x, feedback } : x)));
    setReasonFor(feedback === 'down' && !reason ? m.uuid : null);
    await request('POST', `${base}/messages/${m.uuid}/feedback`, { feedback, reason }, token).catch(() => undefined);
  }
  const recorder = useAudioRecorder(VOICE);
  const scroll = useRef<ScrollViewInstance>(null);

  useEffect(() => {
    if (!visible || !base) return;
    request<{ data: LumStatus }>('GET', base, undefined, token).then((r) => {
      setStatus(r.data);
      if (explain && r.data.available) void explainNow(explain, lang);
    }).catch((e) => setError(messageOf(e)));
    // Once each time the sheet opens.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible, base, token]);

  async function explainNow(what: { item: string; response: unknown | null }, inLanguage: string) {
    lastExplain.current = what;
    const ticket = ++pending.current;
    setBusy(true);
    setError(undefined);
    try {
      const r = await request<{ data: LumReply }>('POST', `${base}/explain`, { item: what.item, response: what.response, language: inLanguage, conversation }, token);
      if (ticket !== pending.current) return;
      setConversation(r.data.conversation);
      setMessages((m) => [...m, r.data.question, r.data.reply]);
      setReveal({ uuid: r.data.reply.uuid, words: 0 });
      setStatus((s) => (s ? { ...s, remaining_today: r.data.remaining_today } : s));
      if (little) void sayReply(r.data.reply, inLanguage);
    } catch (e) {
      if (ticket !== pending.current) return;
      if (e instanceof ApiError && (e.status === 423 || e.status === 429)) setStatus((s) => (s ? { ...s, available: false, message: e.message } : s));
      else setError(messageOf(e));
    } finally {
      if (ticket === pending.current) setBusy(false);
    }
  }

  function switchLanguage(next: string) {
    if (next === lang) return;
    setLang(next);
    if (lastExplain.current && messages.some((m) => m.role === 'lumi') && !busy) void explainNow(lastExplain.current, next);
  }

  async function reportWording(m: LumMessage) {
    setMessages((all) => all.map((x) => (x.uuid === m.uuid ? { ...x, withdrawn: true } : x)));
    await request('POST', `${base}/messages/${m.uuid}/report`, {}, token).catch(() => undefined);
    void send({ text: lang === 'zu' ? 'Ngicela usho lokho ngenye indlela.' : 'Can you say that another way?', input: 'text' });
  }

  async function send(body: { text?: string; image?: string; input: 'text' | 'voice' | 'photo'; tool?: LumTool }) {
    if (busy || !base) return;
    const ticket = ++pending.current;
    setBusy(true);
    setError(undefined);
    try {
      const form = new FormData();
      if (body.text) form.append('text', body.text);
      if (body.image) form.append('image', { uri: body.image, name: 'question.jpg', type: 'image/jpeg' } as unknown as Blob);
      form.append('input', body.input);
      if (conversation) form.append('conversation', conversation);
      Object.entries({ ...context, tool: body.tool, language: lang }).forEach(([k, v]) => v !== undefined && form.append(`context[${k}]`, typeof v === 'boolean' ? (v ? '1' : '0') : String(v)));
      const r = await request<{ data: LumReply }>('POST', `${base}/messages`, form, token);
      if (ticket !== pending.current) return; // stopped while waiting
      setConversation(r.data.conversation);
      setMessages((m) => [...m, r.data.question, r.data.reply]);
      setReveal({ uuid: r.data.reply.uuid, words: 0 });
      setStatus((s) => (s ? { ...s, remaining_today: r.data.remaining_today } : s));
      setText('');
      setInput('text');
      if (little) void sayReply(r.data.reply, lang);
      setTimeout(() => scroll.current?.scrollToEnd({ animated: true }), 50);
    } catch (e) {
      if (ticket !== pending.current) return;
      if (e instanceof ApiError && (e.status === 423 || e.status === 429)) setStatus((s) => (s ? { ...s, available: false, message: e.message } : s));
      else setError(messageOf(e));
    } finally {
      if (ticket === pending.current) setBusy(false);
    }
  }

  async function photo(fromCamera: boolean) {
    const perm = fromCamera ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) return setError(fromCamera ? tr('ui.lumora-needs-the-camera-to-read') : tr('ui.lumora-needs-your-photos-to-read'));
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
        form.append('language', lang);
        const r = await request<{ data: { text: string } }>('POST', `${base}/transcribe`, form, token);
        setText(r.data.text);
        setInput('voice');
        setTyping(true);
      } catch (e) {
        setError(messageOf(e));
      } finally {
        setBusy(false);
      }
      return;
    }
    const perm = await requestRecordingPermissionsAsync();
    if (!perm.granted) return setError(tr('ui.lumora-needs-the-microphone-to-hear'));
    await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
    await recorder.prepareToRecordAsync();
    recorder.record();
    setRecording(true);
  }

  const closed = status && !status.available;
  const canVoice = status?.voice && status.server_voice;
  const lastLumi = [...messages].reverse().find((m) => m.role === 'lumi');
  const chips = little ? [] : [
    ...(context.type === 'item' && context.finished ? [tr('ui.why-is-my-answer-wrong')] : []),
    ...(context.type === 'item' ? [tr('ui.give-me-a-hint')] : []),
    ...(hasTopic ? [tr('ui.explain-it-another-way'), tr('ui.show-me-an-example')] : [tr('ui.what-should-i-learn-next')]),
  ];

  return (
    <Modal visible={visible} animationType="slide" presentationStyle="pageSheet" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={[styles.sheet, { backgroundColor: c.background }]}>
        <View style={[styles.header, { borderColor: c.border }]}>
          <Lumi size={44} />
          <View style={{ flex: 1 }}>
            <Text style={[styles.h2, { color: c.text }]}>{little ? tr('ui.talk-to-lumi') : tr('ui.ask-lumi')}</Text>
            <Text style={[styles.small, { color: c.textMuted }]}>{title ?? tr('ui.your-learning-coach')}{status?.remaining_today != null ? ` · ${status.remaining_today} questions left today` : ''}</Text>
          </View>
          <View style={[styles.langs, { borderColor: c.border }]} accessibilityRole="radiogroup" accessibilityLabel={tr('ui.language')}>
            {langs.map((l) => (
              <Pressable key={l} accessibilityRole="radio" accessibilityState={{ checked: lang === l }} onPress={() => switchLanguage(l)} style={[styles.lang, lang === l && { backgroundColor: c.primary }]}>
                <Text style={[styles.small, { color: lang === l ? c.onPrimary : c.text }]}>{VOICE_NAMES[l] ?? l}</Text>
              </Pressable>
            ))}
          </View>
          <Pressable accessibilityRole="button" accessibilityLabel={tr('strengths.close')} onPress={onClose} style={styles.icon}><Text style={[styles.h2, { color: c.text }]}>×</Text></Pressable>
        </View>

        {lesson && !little && (
          <Pressable accessibilityRole="button" accessibilityState={{ expanded: showLesson }} onPress={() => setShowLesson((v) => !v)} style={[styles.lesson, { backgroundColor: c.surface, borderColor: c.border }]}>
            <Text style={[styles.small, { color: c.textMuted }]}>YOUR LESSON · {showLesson ? 'hide' : 'show'}</Text>
            <Text style={[styles.h3, { color: c.text }]}>{lesson.title}</Text>
            {showLesson && <Text style={[styles.body, { color: c.text }]}>{lesson.text}</Text>}
          </Pressable>
        )}
        <ScrollView ref={scroll} contentContainerStyle={styles.list} accessibilityLiveRegion="polite" onContentSizeChange={() => scroll.current?.scrollToEnd({ animated: true })}>
          <Text style={[styles.small, { color: c.textMuted, textAlign: 'center' }]}>{studio ? tr('ui.your-chats-with-lumi-are-private') : tr('ui.your-grownup-can-see-these-chats')}</Text>
          {messages.length === 0 && !closed && (
            <Text style={[styles.body, styles.intro, { backgroundColor: c.accentSoft, color: c.text, fontSize: little ? 20 : 15, fontFamily: little ? fontFamily.bodyBold : fontFamily.body }]}>
              {context.type === 'item' ? tr('ui.stuck-on-this-question-tell-me') : little ? tr('ui.hi-tap-the-mic-and-ask') : tr('ui.ask-about-anything-in-your-lessons')}
            </Text>
          )}
          {messages.map((m) => {
            const text = reveal?.uuid === m.uuid ? m.text.split(/(\s+)/).slice(0, reveal.words).join('') : m.text;
            const last = m.uuid === lastLumi?.uuid;
            return (
              <View key={m.uuid} style={{ gap: 8 }}>
                <View style={[styles.bubble, m.role === 'learner' ? { alignSelf: 'flex-end', backgroundColor: c.primary } : { alignSelf: 'flex-start', backgroundColor: c.surface, borderColor: c.border, borderWidth: 1 }]}>
                  {m.input === 'photo' && m.role === 'learner' && <Text style={[styles.small, { color: c.onPrimary }]}>📷 Photo</Text>}
                  {m.withdrawn ? <Text style={[styles.body, { color: c.textMuted, fontStyle: 'italic' }]}>{tr('ui.thanks-for-telling-us-lumi-will')}</Text>
                    : m.role === 'lumi' && !little
                    ? <RichText text={text} maths={studio} style={{ ...styles.body, color: c.text }} />
                    : <Text style={[styles.body, { color: m.role === 'learner' ? c.onPrimary : c.text, fontSize: little && m.role === 'lumi' ? 20 : 15 }]}>{text}</Text>}
                  {m.role === 'lumi' && reveal?.uuid !== m.uuid && !m.withdrawn && (
                    <View style={styles.chips}>
                      {m.sources.map((src) => (
                        <Pressable key={src.topic} accessibilityRole="link" onPress={() => { onClose(); router.push(`/topic/${src.topic}`); }} style={[styles.chip, { backgroundColor: c.accentSoft }]}>
                          <Text style={[styles.small, { color: c.text }]}>{tr('ui.from-your-lesson', { title: src.title })}</Text>
                        </Pressable>
                      ))}
                      <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.read-aloud')} onPress={() => void sayReply(m, m.language ?? 'en')} style={styles.tiny}><Text>🔊</Text></Pressable>
                      {!little && (
                        <>
                          <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.helpful')} accessibilityState={{ selected: m.feedback === 'up' }} onPress={() => void rate(m, 'up')} style={[styles.tiny, m.feedback === 'up' && styles.picked]}><Text>👍</Text></Pressable>
                          <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.not-helpful')} accessibilityState={{ selected: m.feedback === 'down' }} onPress={() => void rate(m, 'down')} style={[styles.tiny, m.feedback === 'down' && styles.picked]}><Text>👎</Text></Pressable>
                          <Pressable accessibilityRole="button" onPress={() => void reportWording(m)}><Text style={[styles.small, { color: c.textMuted, textDecorationLine: 'underline' }]}>{tr('ui.report-wording')}</Text></Pressable>
                        </>
                      )}
                    </View>
                  )}
                  {reasonFor === m.uuid && (
                    <View style={styles.chips} accessibilityLabel={tr('ui.what-was-wrong')}>
                      {REASONS().map((r) => <Pressable key={r.key} accessibilityRole="button" onPress={() => void rate(m, 'down', r.key)} style={[styles.chip, { borderWidth: 1, borderColor: c.border }]}><Text style={[styles.small, { color: c.text }]}>{r.label}</Text></Pressable>)}
                    </View>
                  )}
                </View>
                {little && last && !reveal && (m.choices?.length ?? 0) > 0 && (
                  <View style={styles.choices} accessibilityLabel={tr('ui.tap-an-answer')}>
                    {m.choices!.map((ch) => (
                      <Pressable key={ch.text} accessibilityRole="button" disabled={busy} onPress={() => { void deviceReadAloud.speak(ch.text, { language }); void send({ text: ch.text, input: 'text' }); }}
                        style={[styles.choice, { borderColor: c.primary, backgroundColor: c.surface }]}>
                        <Text style={{ fontSize: 30 }}>{ch.emoji}</Text>
                        <Text style={[styles.choiceText, { color: c.text }]}>{ch.text}</Text>
                      </Pressable>
                    ))}
                  </View>
                )}
              </View>
            );
          })}
          {busy && <ActivityIndicator color={c.primary} accessibilityLabel={tr('ui.lumi-is-thinking')} />}
          {closed && (
            <View style={[styles.closed, { backgroundColor: c.accentSoft, flexWrap: 'wrap' }]}>
              <Lumi size={40} /><Text style={[styles.body, { color: c.text, flex: 1, fontFamily: fontFamily.bodyBold }]}>{status.message}</Text>
              {status.reason === 'plan' && studio && (asked
                ? <Text style={[styles.small, { color: c.text }]}>{tr('ui.asked-your-grownup-will-see-it')}</Text>
                : <Pressable accessibilityRole="button" onPress={() => void request('POST', `/learners/${learner?.uuid}/approvals`, { kind: 'plan', plan: 'premium', note: tr('ui.premium-note') }, token).then(() => setAsked(true)).catch((e) => setError(messageOf(e)))} style={[styles.send, { flex: 0, paddingHorizontal: 16, backgroundColor: c.primary }]}>
                    <Text style={[styles.sendText, { color: c.onPrimary }]}>{tr('ui.ask-my-grownup-for-premium')}</Text>
                  </Pressable>)}
            </View>
          )}
          {error && <Text accessibilityRole="alert" style={[styles.body, { color: '#B42318' }]}>{error}</Text>}
        </ScrollView>

        {!closed && (
          <View style={[styles.composer, { borderColor: c.border }]}>
            {chips.length > 0 && !busy && (
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
                {chips.map((ch) => <Pressable key={ch} accessibilityRole="button" onPress={() => void send({ text: ch, input: 'text' })} style={[styles.chip, { borderWidth: 1, borderColor: c.border }]}><Text style={[styles.small, { color: c.text, fontSize: 13 }]}>{ch}</Text></Pressable>)}
              </ScrollView>
            )}
            {studio && hasTopic && !busy && (
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
                {TOOLS().map((t) => <Pressable key={t.key} accessibilityRole="button" onPress={() => void send({ text: t.ask, input: 'text', tool: t.key })} style={[styles.chip, { backgroundColor: c.accentSoft }]}><Text style={[styles.small, { color: c.text, fontSize: 13 }]}>{t.label}</Text></Pressable>)}
              </ScrollView>
            )}
            {little && !typing ? (
              <View style={styles.littleRow}>
                {canVoice && (
                  <Pressable accessibilityRole="button" accessibilityLabel={recording ? tr('ui.stop-recording') : tr('ui.talk-to-lumi')} onPress={() => void voice()} style={[styles.bigMic, { backgroundColor: recording ? c.primary : c.accentSoft }]}><Text style={{ fontSize: 36 }}>🎤</Text></Pressable>
                )}
                <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.show-lumi-a-photo')} onPress={() => void photo(true)} style={[styles.round, { width: 64, height: 64, borderRadius: 32, backgroundColor: c.accentSoft }]}><Text style={{ fontSize: 28 }}>📷</Text></Pressable>
                {busy ? (
                  <Pressable accessibilityRole="button" onPress={stop} style={[styles.send, { flex: 0, paddingHorizontal: 20, borderWidth: 2, borderColor: c.border }]}><Text style={[styles.sendText, { color: c.text }]}>{tr('ui.stop')}</Text></Pressable>
                ) : (
                  <Pressable accessibilityRole="button" onPress={() => setTyping(true)}><Text style={[styles.small, { color: c.textMuted, textDecorationLine: 'underline' }]}>{tr('ui.a-grownup-can-type')}</Text></Pressable>
                )}
              </View>
            ) : (
              <>
                {input === 'voice' && text !== '' && <Text style={[styles.small, { color: c.textMuted }]}>{tr('ui.check-the-words-then-send')}</Text>}
                <TextInput value={text} onChangeText={setText} placeholder={recording ? tr('ui.listening-tap-the-mic-to-stop') : tr('ui.type-your-question')} placeholderTextColor={c.textMuted} multiline maxLength={1500} accessibilityLabel={tr('ui.your-question')}
                  style={[styles.input, { borderColor: c.border, color: c.text, backgroundColor: c.surface }]} />
                <View style={styles.actions}>
                  {canVoice && (
                    <Pressable accessibilityRole="button" accessibilityLabel={recording ? tr('ui.stop-recording') : tr('ui.ask-by-voice')} onPress={() => void voice()} style={[styles.round, { backgroundColor: recording ? c.primary : c.accentSoft }]}><Text style={styles.emoji}>🎤</Text></Pressable>
                  )}
                  <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.take-a-photo-of-the-question')} onPress={() => void photo(true)} style={[styles.round, { backgroundColor: c.accentSoft }]}><Text style={styles.emoji}>📷</Text></Pressable>
                  <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.choose-a-photo-of-the-question')} onPress={() => void photo(false)} style={[styles.round, { backgroundColor: c.accentSoft }]}><Text style={styles.emoji}>🖼️</Text></Pressable>
                  {busy || reveal ? (
                    <Pressable accessibilityRole="button" onPress={stop} style={[styles.send, { borderWidth: 2, borderColor: c.border }]}><Text style={[styles.sendText, { color: c.text }]}>{tr('ui.stop')}</Text></Pressable>
                  ) : (
                    <Pressable accessibilityRole="button" disabled={!text.trim()} onPress={() => void send({ text: text.trim(), input })} style={[styles.send, { backgroundColor: c.primary, opacity: !text.trim() ? 0.4 : 1 }]}>
                      <Text style={[styles.sendText, { color: c.onPrimary }]}>{tr('ui.send')}</Text>
                    </Pressable>
                  )}
                </View>
              </>
            )}
            {conversation && messages.length > 1 && !saved && !little && (
              <Pressable accessibilityRole="button" onPress={() => void request('POST', `${base}/conversations/${conversation}/save`, {}, token).then(() => setSaved(true)).catch((e) => setError(messageOf(e)))}>
                <Text style={[styles.small, { color: c.textMuted, textDecorationLine: 'underline' }]}>{tr('ui.save-this-chat-photos-are-deleted')}</Text>
              </Pressable>
            )}
            {saved && <Text style={[styles.small, { color: c.textMuted }]}>{tr('ui.saved-for-12-months')}</Text>}
            {conversation && messages.length > 1 && !little && handoffDraft === null && (
              <Pressable accessibilityRole="button" onPress={() => void request<{ data: Handoff }>('POST', `${base}/conversations/${conversation}/ask-teacher`, {}, token).then((r) => setHandoffDraft(r.data)).catch((e) => setError(messageOf(e)))}>
                <Text style={[styles.small, { color: c.textMuted, textDecorationLine: 'underline' }]}>{tr('room.askTeacher')}</Text>
              </Pressable>
            )}
            {handoffDraft && (
              <View style={{ gap: 6, padding: 10, borderRadius: 14, backgroundColor: c.backgroundAlt }}>
                <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{tr('room.handoffTitle')}</Text>
                <Text style={[styles.small, { color: c.textMuted }]}>{tr('room.handoffBody')}</Text>
                <TextInput value={handoffDraft.summary} onChangeText={(v) => setHandoffDraft({ ...handoffDraft, summary: v })} maxLength={1500} multiline accessibilityLabel={tr('room.handoffTitle')}
                  style={{ borderWidth: 1, borderColor: c.border, borderRadius: 12, padding: 8, color: c.text, minHeight: 80, fontFamily: fontFamily.body }} />
                <Pressable accessibilityRole="button" disabled={handoffDraft.summary.trim().length < 10} onPress={() => { handoffStore.set({ summary: handoffDraft.summary.trim(), subject: handoffDraft.subject }); onClose(); router.push('/teachers'); }}
                  style={[styles.send, { backgroundColor: c.primary, opacity: handoffDraft.summary.trim().length < 10 ? 0.4 : 1 }]}>
                  <Text style={[styles.sendText, { color: c.onPrimary }]}>{tr('room.handoffUse')}</Text>
                </Pressable>
              </View>
            )}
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
  h3: { fontFamily: fontFamily.headingBold, fontSize: 16 },
  lesson: { margin: 12, marginBottom: 0, padding: 12, borderWidth: 1, borderRadius: 16, gap: 4 },
  tiny: { width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center' },
  picked: { backgroundColor: 'rgba(0,0,0,0.08)' },
  choices: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  choice: { flexDirection: 'row', alignItems: 'center', gap: 8, minHeight: 64, borderWidth: 2, borderRadius: 28, paddingHorizontal: 18 },
  choiceText: { fontFamily: fontFamily.heading, fontSize: 20 },
  littleRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 16 },
  langs: { flexDirection: 'row', borderWidth: 1, borderRadius: 999, padding: 2 },
  lang: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 },
  bigMic: { width: 84, height: 84, borderRadius: 42, alignItems: 'center', justifyContent: 'center' },
});
