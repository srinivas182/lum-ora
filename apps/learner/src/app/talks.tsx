import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type TalkView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const when = (iso: string) => new Date(iso).toLocaleString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

/** Sprint 22A: Career Talks in the app, the same as the website. */
export default function TalksScreen() {
  const t = useT();
  const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}/talks` : null;
  const [list, setList] = useState<TalkView[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = useCallback(() => { if (base) request<{ data: TalkView[] }>('GET', base, undefined, token).then((r) => setList(r.data)).catch((e) => setError(messageOf(e))); }, [base, token]);
  useEffect(load, [load]);
  const act = (x: TalkView, what: 'register' | 'unregister') => { if (base) { setError(null); request('POST', `${base}/${x.uuid}/${what}`, {}, token).then(load).catch((e) => setError(messageOf(e))); } };
  const watch = (x: TalkView) => { if (base) request<{ data: { url: string } }>('GET', `${base}/${x.uuid}/recording`, undefined, token).then((r) => Linking.openURL(r.data.url)).catch((e) => setError(messageOf(e))); };
  const box = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('talk.title')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>🎤 {t('talk.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('talk.intro')}</Text>
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {list?.length === 0 && <View style={box}><Text style={[styles.body, { color: c.text }]}>{t('talk.none')}</Text></View>}
      {list?.map((x) => (
        <View key={x.uuid} style={box}>
          <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{x.state === 'live' ? '🔴 ' : ''}{tk(`talk.state.${x.state}`)}</Text>
          <Text style={[styles.h2, { color: c.text }]}>{x.title}</Text>
          <Text style={[styles.bold, { color: c.text }]}>{t('talk.with', { name: x.speaker.name })}{x.speaker.title ? ` · ${x.speaker.title}` : ''}</Text>
          <Text style={[styles.small, { color: c.textMuted }]}>{t('talk.at', { when: when(x.starts_at), mins: x.minutes })}</Text>
          <Text style={[styles.small, { color: c.text }]}>{x.about}</Text>
          {x.sponsor && <Text style={[styles.small, { color: c.textMuted }]}>{t('talk.sponsor', { name: x.sponsor.name })}</Text>}
          {x.state === 'live' && x.registration === 'registered' && <Button label={t('talk.join')} onPress={() => router.push({ pathname: '/talk-room/[uuid]', params: { uuid: x.uuid, title: x.title } })} />}
          {x.state !== 'past' && !x.registration && !x.full && <Button label={t('talk.register')} onPress={() => act(x, 'register')} />}
          {x.state !== 'past' && !x.registration && x.full && <Text style={[styles.bold, { color: c.text }]}>{t('talk.full')}</Text>}
          {x.registration === 'registered' && x.state === 'upcoming' && <><Text style={[styles.bold, { color: c.text }]}>✓ {t('talk.registered')}</Text><Button variant="link" label={t('talk.unregister')} onPress={() => act(x, 'unregister')} /></>}
          {x.registration === 'awaiting_parent' && <Text style={[styles.bold, { color: c.text }]}>{t('talk.awaiting')}</Text>}
          {x.recording && <Button variant="ghost" label={`▶ ${t('talk.watch')}`} onPress={() => watch(x)} />}
        </View>
      ))}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  h2: { fontFamily: fontFamily.heading, fontSize: 21 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 18 },
  card: { borderWidth: 1, padding: 14, gap: 8 },
});
