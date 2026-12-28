import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type CompetitionView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const day = (iso: string) => new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' });
const medal: Record<string, string> = { winner: '🥇', runner_up: '🥈', third: '🥉', mention: '🎖️' };

/** Sprint 19C: Lumora competitions in the app, the same as the website. */
export default function CompetitionsScreen() {
  const t = useT();
  const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}/competitions` : null;
  const [list, setList] = useState<CompetitionView[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  useEffect(() => {
    if (!base) return;
    request<{ data: CompetitionView[] }>('GET', base, undefined, token).then((r) => setList(r.data)).catch((e) => setError(messageOf(e)));
  }, [base, token]);
  const act = (x: CompetitionView, what: 'enter' | 'withdraw') => {
    if (!base) return;
    setError(null); setBusy(x.uuid);
    request<{ data: CompetitionView }>('POST', `${base}/${x.uuid}/${what}`, {}, token)
      .then((r) => setList((l) => (l ?? []).map((y) => (y.uuid === x.uuid ? r.data : y))))
      .catch((e) => setError(messageOf(e))).finally(() => setBusy(null));
  };
  const box = [styles.section, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];
  const soft = { backgroundColor: c.backgroundAlt, borderRadius: 12, padding: 10 };

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('comp.title')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>🏆 {t('comp.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('comp.intro')}</Text>
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {list && list.length === 0 && <View style={box}><Text style={[styles.body, { color: c.text }]}>{t('comp.none')}</Text></View>}
      {list?.map((x) => {
        const entered = x.entry?.status === 'submitted';
        return (
          <View key={x.uuid} style={box}>
            <View style={styles.wrap}>
              <Text style={[styles.chip, styles.small, { backgroundColor: c.accentSoft, color: c.text, fontFamily: fontFamily.bodyBold }]}>{tk(`comp.state.${x.state}`)}</Text>
              <Text style={[styles.small, { color: c.textMuted }]}>{x.engine === 'design' ? `🎨 ${t('comp.engine.design')}` : `💻 ${t('comp.engine.code')}`} · {t('comp.ages', { from: x.age_from, to: x.age_to })}</Text>
            </View>
            <Text style={[styles.h2, { color: c.text }]}>{x.title}</Text>
            <Text style={[styles.body, { color: c.text }]}>{x.brief}</Text>
            <Text style={[styles.small, soft, { color: c.text }]}>🎁 {t('comp.prize')}: {x.prize}</Text>
            {x.sponsor && <Text style={[styles.small, { color: c.textMuted }]}>{t('talk.sponsor', { name: x.sponsor.name })}</Text>}
            {x.state === 'open' && <Text style={[styles.bold, { color: c.text }]}>{t('comp.closes', { date: day(x.closes_at) })}</Text>}
            <Pressable accessibilityRole="button" accessibilityState={{ expanded: open === x.uuid }} onPress={() => setOpen(open === x.uuid ? null : x.uuid)}>
              <Text style={[styles.link, { color: c.text }]}>{open === x.uuid ? '▾' : '▸'} {t('comp.how')}</Text>
            </Pressable>
            {open === x.uuid && (
              <View style={{ gap: 4 }}>
                {x.rubric.map((r) => <Text key={r.key} style={[styles.small, { color: c.text }]}>• {r.label}{r.weight > 1 ? ` (×${r.weight})` : ''}</Text>)}
                <Text style={[styles.small, { color: c.text }]}>{x.rules}</Text>
                <Text style={[styles.small, { color: c.textMuted }]}>{t('comp.fair')}</Text>
              </View>
            )}
            {x.state === 'open' && x.eligible && (
              <View style={{ gap: 8 }}>
                {x.challenge && <Button label={entered ? t('comp.change') : t('comp.make')} onPress={() => router.push(`/build/${x.challenge}`)} />}
                {!entered && x.entry?.status !== 'awaiting_parent' && <Button variant="ghost" label={t('comp.submit')} loading={busy === x.uuid} onPress={() => act(x, 'enter')} />}
                {entered && <Button variant="link" label={t('comp.resubmit')} disabled={busy === x.uuid} onPress={() => act(x, 'enter')} />}
                {x.entry && x.entry.status !== 'withdrawn' && <Button variant="link" label={t('comp.withdraw')} disabled={busy === x.uuid} onPress={() => act(x, 'withdraw')} />}
              </View>
            )}
            {x.entry && <Text style={[styles.bold, soft, { backgroundColor: c.accentSoft, color: c.text }]}>{tk(`comp.entry.${x.entry.status}`)}</Text>}
            {x.state === 'results' && x.results && (
              <View style={{ gap: 4 }}>
                {x.entry?.award && <Text style={[styles.h2, { color: c.text }]}>{medal[x.entry.award]} {tk(`comp.you.${x.entry.award}`)}</Text>}
                <Text style={[styles.bold, { color: c.text }]}>{t('comp.results')}</Text>
                {x.results.map((r, i) => <Text key={i} style={[styles.body, { color: c.text }]}>{medal[r.award]} {tk(`comp.award.${r.award}`)}: {r.first_name}{r.grade ? `, ${t('comp.grade', { g: r.grade })}` : ''}</Text>)}
              </View>
            )}
          </View>
        );
      })}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  h2: { fontFamily: fontFamily.heading, fontSize: 22 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 14, textDecorationLine: 'underline', paddingVertical: 8 },
  section: { borderWidth: 1, padding: 14, gap: 8 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  chip: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, overflow: 'hidden' },
});
