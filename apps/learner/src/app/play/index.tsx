import { GAMES, GAME_ICON } from '@lumora/core';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { request, type GamesView } from '@/lib/api';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';

/** Play and learn (Sprint 11A): the four early learning games, the same as the website. */
export default function PlayScreen() {
  const t = useT();
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const c = world.colors;
  const [view, setView] = useState<GamesView | null>(null);
  useEffect(() => {
    if (learner) request<{ data: GamesView }>('GET', `/learners/${learner.uuid}/games`, undefined, learnerToken ?? guardianToken).then((r) => setView(r.data)).catch(() => undefined);
  }, [learner, learnerToken, guardianToken]);
  return (
    <WorldScreen footer={<WorldNav />}>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('games.title')}</Text>
      <View style={styles.grid}>
        {GAMES.map((g) => (
          <Pressable key={g} accessibilityRole="button" accessibilityLabel={t(`games.${g}`)}
            onPress={() => { void deviceReadAloud.speak(t(`games.${g}`), { language: learner?.home_language ?? 'en' }); router.push(`/play/${g}`); }}
            style={[styles.tile, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
            <Text style={{ fontSize: 64 }}>{GAME_ICON[g]}</Text>
            <Text style={[styles.name, { color: c.text }]}>{t(`games.${g}`)}</Text>
            {view && <Text style={[styles.small, { color: c.textMuted }]}>{t('games.grownups', { level: view.games[g].level, max: view.games[g].max })}</Text>}
          </Pressable>
        ))}
      </View>
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 32 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 14 },
  tile: { width: '47%', minHeight: 170, borderWidth: 2, alignItems: 'center', justifyContent: 'center', gap: 6, padding: 12 },
  name: { fontFamily: fontFamily.heading, fontSize: 24 },
  small: { fontFamily: fontFamily.body, fontSize: 11 },
});
