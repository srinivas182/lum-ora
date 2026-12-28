import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { CareerTile, HelperTile } from '@/components/careers';
import { WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { request, type CareerCard, type CareerHelper, type CareersOverview, type StrengthMapView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/** Every career, to browse and search (Sprint 8C, S8-3), the same as the website. Ages 1–7 see the helpers. */
export default function CareersScreen() {
  const { world } = useWorld();
  const t = useT();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const [q, setQ] = useState('');
  const [area, setArea] = useState('');
  const [areas, setAreas] = useState<{ key: string; name: string; icon: string }[]>([]);
  const [list, setList] = useState<CareerCard[] | null>(null);
  const [helpers, setHelpers] = useState<CareerHelper[]>([]);
  const [canSave, setCanSave] = useState(false);

  useEffect(() => {
    if (!learner) return;
    request<{ data: CareersOverview }>('GET', `/learners/${learner.uuid}/careers?lang=${locale}`, undefined, token).then((r) => { setCanSave(r.data.can_save); setHelpers(r.data.helpers); }).catch(() => undefined);
    request<{ data: StrengthMapView }>('GET', `/learners/${learner.uuid}/strength-map?lang=${locale}`, undefined, token).then((r) => setAreas(r.data.areas.map((a) => ({ key: a.key, name: a.name, icon: a.icon })))).catch(() => undefined);
  }, [learner, token, locale]);
  useEffect(() => {
    if (!learner || world.key === 'little') return;
    const id = setTimeout(() => {
      const qs = new URLSearchParams({ all: '1', lang: locale, ...(area ? { area } : {}), ...(q.trim() ? { q: q.trim() } : {}) });
      request<{ data: { careers: CareerCard[] } }>('GET', `/learners/${learner.uuid}/careers?${qs.toString()}`, undefined, token).then((r) => setList(r.data.careers)).catch(() => undefined);
    }, 250);
    return () => clearTimeout(id);
  }, [learner, token, locale, q, area, world.key]);

  const toggle = (card: CareerCard) => {
    if (!learner) return;
    request(card.saved ? 'DELETE' : 'POST', `/learners/${learner.uuid}/careers/${card.slug}/save`, undefined, token)
      .then(() => setList((l) => l && l.map((x) => (x.slug === card.slug ? { ...x, saved: !card.saved } : x)))).catch(() => undefined);
  };

  if (world.key === 'little') {
    return (
      <WorldScreen footer={<WorldNav />}>
        <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('careers.helpers')}</Text>
        <View style={styles.grid}>{helpers.map((h) => <HelperTile key={h.slug} h={h} />)}</View>
      </WorldScreen>
    );
  }

  return (
    <WorldScreen footer={<WorldNav />}>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('careers.all')}</Text>
      {(learner?.age ?? 0) >= 13 && (
        <Pressable accessibilityRole="link" onPress={() => router.push('/cv')} style={[styles.chip, { borderColor: c.border, backgroundColor: c.accentSoft, alignSelf: 'flex-start', minHeight: world.touchTarget, justifyContent: 'center' }]}>
          <Text style={[styles.chipText, { color: c.text }]}>📄 {t('cv.open')}</Text>
        </Pressable>
      )}
      {(learner?.age ?? 0) >= 10 && (
        <Pressable accessibilityRole="link" onPress={() => router.push('/talks')} style={[styles.chip, { borderColor: c.border, backgroundColor: c.accentSoft, alignSelf: 'flex-start', minHeight: world.touchTarget, justifyContent: 'center' }]}>
          <Text style={[styles.chipText, { color: c.text }]}>🎤 {t('talk.home')}</Text>
        </Pressable>
      )}
      {(learner?.age ?? 0) >= 14 && (
        <Pressable accessibilityRole="link" onPress={() => router.push('/opportunities')} style={[styles.chip, { borderColor: c.border, backgroundColor: c.accentSoft, alignSelf: 'flex-start', minHeight: world.touchTarget, justifyContent: 'center' }]}>
          <Text style={[styles.chipText, { color: c.text }]}>🏗️ {t('opp.home')}</Text>
        </Pressable>
      )}
      {(learner?.age ?? 0) >= 13 && (
        <Pressable accessibilityRole="link" onPress={() => router.push('/mentors')} style={[styles.chip, { borderColor: c.border, backgroundColor: c.accentSoft, alignSelf: 'flex-start', minHeight: world.touchTarget, justifyContent: 'center' }]}>
          <Text style={[styles.chipText, { color: c.text }]}>🧭 {t('men.home')}</Text>
        </Pressable>
      )}
      {(learner?.age ?? 0) >= 13 && (
        <Pressable accessibilityRole="link" onPress={() => router.push('/bursaries')} style={[styles.chip, { borderColor: c.border, backgroundColor: c.accentSoft, alignSelf: 'flex-start', minHeight: world.touchTarget, justifyContent: 'center' }]}>
          <Text style={[styles.chipText, { color: c.text }]}>💰 {t('bur.open')}</Text>
        </Pressable>
      )}
      <Pressable accessibilityRole="link" onPress={() => router.push('/subject-guide')} style={[styles.chip, { borderColor: c.border, backgroundColor: c.accentSoft, alignSelf: 'flex-start', minHeight: world.touchTarget, justifyContent: 'center' }]}>
        <Text style={[styles.chipText, { color: c.text }]}>🧭 {t('sg.open')}</Text>
      </Pressable>
      <Pressable accessibilityRole="link" onPress={() => router.push('/aps')} style={[styles.chip, { borderColor: c.border, backgroundColor: c.accentSoft, alignSelf: 'flex-start', minHeight: world.touchTarget, justifyContent: 'center' }]}>
        <Text style={[styles.chipText, { color: c.text }]}>🎓 {t('aps.open')}</Text>
      </Pressable>
      <TextInput value={q} onChangeText={setQ} placeholder={t('careers.search')} accessibilityLabel={t('careers.search')} placeholderTextColor={c.textMuted}
        style={[styles.input, { borderColor: c.border, backgroundColor: c.surface, color: c.text, borderRadius: world.radius.md, minHeight: world.touchTarget }]} />
      <View style={styles.chips}>
        {[{ key: '', name: t('careers.area.all'), icon: '' }, ...areas].map((a) => (
          <Pressable key={a.key || 'all'} accessibilityRole="button" accessibilityState={{ selected: area === a.key }} onPress={() => setArea(a.key)}
            style={[styles.chip, { borderColor: c.border, backgroundColor: area === a.key ? c.accentSoft : c.surface }]}>
            <Text style={[styles.chipText, { color: c.text }]}>{a.icon} {a.name}</Text>
          </Pressable>
        ))}
      </View>
      {list && list.length === 0 && <Text style={[styles.chipText, { color: c.text }]}>{t('careers.none')}</Text>}
      {list?.map((card) => <CareerTile key={card.slug} c={card} onSave={canSave ? toggle : undefined} />)}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  input: { borderWidth: 1, paddingHorizontal: 14, fontFamily: fontFamily.body, fontSize: 16 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8, minHeight: 40, justifyContent: 'center' },
  chipText: { fontFamily: fontFamily.bodyBold, fontSize: 14 },
});
